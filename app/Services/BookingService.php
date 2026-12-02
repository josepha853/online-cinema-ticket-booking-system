<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\BookingStatusHistory;
use App\Models\Cancellation;
use App\Models\CancellationPolicy;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\Refund;
use App\Models\ReschedulingRequest;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\TicketType;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingService
{
    public function __construct(
        private readonly TicketInventory $ticketInventory,
        private readonly CheckoutPricing $pricing,
    ) {}

    /**
     * @param  array<int, array{seat_id: int|string, ticket_type_id: int|string}>  $items
     * @return array{subtotal: string, promotion_discount: string, booking_fee: string, total: string, currency: string}
     */
    public function quote(
        User $actor,
        Show $show,
        array $items,
        ?string $promotionCode = null,
        int $loyaltyPoints = 0,
    ): array {
        return DB::transaction(function () use ($actor, $show, $items, $promotionCode, $loyaltyPoints): array {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            if ($user->status !== 'active' || $user->role !== User::ROLE_CUSTOMER) {
                throw new BookingConflictException('This account cannot create bookings.');
            }

            $lockedShow = Show::query()->whereKey($show->getKey())->lockForUpdate()->firstOrFail();
            if (! $lockedShow->isBookable()) {
                throw new BookingConflictException('This show is not accepting bookings.');
            }

            $items = collect($items)
                ->map(fn (array $item): array => [
                    'seat_id' => (int) $item['seat_id'],
                    'ticket_type_id' => (int) $item['ticket_type_id'],
                ])
                ->values();
            $seatIds = $items->pluck('seat_id');
            if ($seatIds->isEmpty() || $seatIds->unique()->count() !== $seatIds->count()) {
                throw new BookingConflictException('Select one or more distinct seats to receive a checkout quote.');
            }

            $typeIds = $items->pluck('ticket_type_id')->unique()->sort()->values();
            $types = TicketType::query()
                ->whereIn('type_id', $typeIds)
                ->orderBy('type_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('type_id');
            if ($types->count() !== $typeIds->count()) {
                throw new BookingConflictException('One or more ticket types are unavailable.');
            }
            foreach ($types as $type) {
                if ((string) $type->show_id !== (string) $lockedShow->getKey()) {
                    throw new BookingConflictException('A ticket type does not belong to this show.');
                }
            }
            foreach ($items->countBy('ticket_type_id') as $typeId => $quantity) {
                if ($types->get($typeId)->quantity_remaining < $quantity) {
                    throw new BookingConflictException('There are not enough tickets remaining in one or more categories.');
                }
            }

            $showSeats = ShowSeat::query()
                ->where('show_id', $lockedShow->getKey())
                ->whereIn('seat_id', $seatIds)
                ->orderBy('seat_id')
                ->lockForUpdate()
                ->with('seat')
                ->get()
                ->keyBy('seat_id');
            if ($showSeats->count() !== $seatIds->count()) {
                throw new BookingConflictException('One or more seats are not available for this show.');
            }
            foreach ($showSeats as $showSeat) {
                if (
                    $showSeat->status !== 'held'
                    || (string) $showSeat->held_by !== (string) $user->getKey()
                    || ! $showSeat->hold_expires_at
                    || ! $showSeat->hold_expires_at->isFuture()
                    || ! $showSeat->seat
                    || ! in_array($showSeat->seat->status, ['active', 'available'], true)
                ) {
                    throw new BookingConflictException('One or more seat holds are no longer valid.');
                }
            }

            if ($loyaltyPoints > 0) {
                $loyaltyAccount = LoyaltyAccount::query()
                    ->where('user_id', $user->getKey())
                    ->lockForUpdate()
                    ->first();
                if (! $loyaltyAccount || $loyaltyAccount->points_balance < $loyaltyPoints) {
                    throw new BookingConflictException('The loyalty points balance is insufficient.');
                }
            }

            $promotion = $this->lockAndValidatePromotion($promotionCode, $user);
            $subtotal = $items->sum(
                fn (array $item): int => $this->pricing->toMinorUnits($types->get($item['ticket_type_id'])->price),
            );
            $breakdown = $this->pricing->calculate($subtotal, $promotion, $loyaltyPoints);

            return [
                'subtotal' => $this->pricing->fromMinorUnits($breakdown['subtotal']),
                'promotion_discount' => $this->pricing->fromMinorUnits($breakdown['promotion_discount']),
                'booking_fee' => $this->pricing->fromMinorUnits($breakdown['booking_fee']),
                'total' => $this->pricing->fromMinorUnits($breakdown['total']),
                'currency' => $this->pricing->currency(),
            ];
        }, 3);
    }

    /**
     * @param  array<int, array{seat_id: int|string, ticket_type_id: int|string}>  $items
     * @return array{booking: Booking, created: bool}
     */
    public function createPending(
        User $actor,
        Show $show,
        array $items,
        string $idempotencyKey,
        ?string $promotionCode = null,
        int $loyaltyPoints = 0,
    ): array
    {
        $promotionCode = $promotionCode === null ? null : strtoupper(trim($promotionCode));
        $items = collect($items)
            ->map(fn (array $item): array => [
                'seat_id' => (int) $item['seat_id'],
                'ticket_type_id' => (int) $item['ticket_type_id'],
            ])
            ->sortBy(fn (array $item): string => sprintf('%012d:%012d', $item['seat_id'], $item['ticket_type_id']))
            ->values()
            ->all();
        $requestHash = hash('sha256', json_encode([
            'show_id' => (int) $show->getKey(),
            'items' => $items,
            'promotion_code' => $promotionCode,
            'loyalty_points' => $loyaltyPoints,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use (
            $actor,
            $show,
            $items,
            $idempotencyKey,
            $promotionCode,
            $loyaltyPoints,
            $requestHash,
        ): array {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            if ($user->status !== 'active' || $user->role !== User::ROLE_CUSTOMER) {
                throw new BookingConflictException('This account cannot create bookings.');
            }

            $lockedShow = Show::query()->whereKey($show->getKey())->lockForUpdate()->firstOrFail();
            $existing = Booking::query()
                ->where('user_id', $user->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                    throw new BookingConflictException('This idempotency key was already used for a different request.');
                }

                return ['booking' => $this->loadBooking($existing), 'created' => false];
            }

            if (! $lockedShow->isBookable()) {
                throw new BookingConflictException('This show is not accepting bookings.');
            }

            $promotion = $this->lockAndValidatePromotion($promotionCode, $user);
            $loyaltyAccount = null;
            if ($loyaltyPoints > 0) {
                $loyaltyAccount = LoyaltyAccount::query()
                    ->where('user_id', $user->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $loyaltyAccount || $loyaltyAccount->points_balance < $loyaltyPoints) {
                    throw new BookingConflictException('The loyalty points balance is insufficient.');
                }
            }

            $typeIds = collect($items)->pluck('ticket_type_id')->unique()->sort()->values();
            $types = TicketType::query()
                ->whereIn('type_id', $typeIds)
                ->orderBy('type_id')
                ->get()
                ->keyBy('type_id');

            if ($types->count() !== $typeIds->count()) {
                throw new BookingConflictException('One or more ticket types are unavailable.');
            }
            foreach ($types as $type) {
                if ((string) $type->show_id !== (string) $lockedShow->getKey()) {
                    throw new BookingConflictException('A ticket type does not belong to this show.');
                }
            }

            $quantities = collect($items)->countBy('ticket_type_id')->sortKeys();
            $reservedTypes = [];
            foreach ($quantities as $typeId => $quantity) {
                $reservedTypes[$typeId] = $this->ticketInventory->reserve($types->get($typeId), (int) $quantity);
            }

            $seatIds = collect($items)->pluck('seat_id')->sort()->values();
            $showSeats = ShowSeat::query()
                ->where('show_id', $lockedShow->getKey())
                ->whereIn('seat_id', $seatIds)
                ->orderBy('seat_id')
                ->lockForUpdate()
                ->with('seat')
                ->get()
                ->keyBy('seat_id');

            if ($showSeats->count() !== $seatIds->count()) {
                throw new BookingConflictException('One or more seats are not available for this show.');
            }

            $expiresAt = null;
            foreach ($showSeats as $showSeat) {
                if (
                    $showSeat->status !== 'held'
                    || (string) $showSeat->held_by !== (string) $user->getKey()
                    || ! $showSeat->hold_expires_at
                    || ! $showSeat->hold_expires_at->isFuture()
                    || ! $showSeat->seat
                    || ! in_array($showSeat->seat->status, ['active', 'available'], true)
                ) {
                    throw new BookingConflictException('One or more seat holds are no longer valid.');
                }

                if ($expiresAt === null || $showSeat->hold_expires_at->lt($expiresAt)) {
                    $expiresAt = $showSeat->hold_expires_at;
                }
            }

            $subtotalCents = 0;
            foreach ($items as $item) {
                $subtotalCents += $this->pricing->toMinorUnits($reservedTypes[$item['ticket_type_id']]->price);
            }
            $breakdown = $this->pricing->calculate($subtotalCents, $promotion, $loyaltyPoints);
            $policy = CancellationPolicy::query()
                ->where('status', 'active')
                ->orderByDesc('policy_id')
                ->lockForUpdate()
                ->first();

            $booking = Booking::query()->create([
                'user_id' => $user->getKey(),
                'booking_reference' => (string) Str::uuid(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'show_id' => $lockedShow->getKey(),
                'subtotal' => $this->pricing->fromMinorUnits($breakdown['subtotal']),
                'promotion_id' => $promotion?->getKey(),
                'promotion_code' => $promotion?->code,
                'promotion_discount' => $this->pricing->fromMinorUnits($breakdown['promotion_discount']),
                'loyalty_points_redeemed' => $breakdown['loyalty_points'],
                'loyalty_discount' => $this->pricing->fromMinorUnits($breakdown['loyalty_discount']),
                'booking_fee' => $this->pricing->fromMinorUnits($breakdown['booking_fee']),
                'currency' => $this->pricing->currency(),
                'cancellation_policy_id' => $policy?->getKey(),
                'cancellation_policy_name' => $policy?->policy_name,
                'cancellation_minimum_notice_hours' => $policy?->minimum_notice_hours,
                'cancellation_fee_type' => $policy?->fee_type,
                'cancellation_fee_value' => $policy?->fee_value,
                'total_amount' => $this->pricing->fromMinorUnits($breakdown['total']),
                'status' => 'pending',
                'expires_at' => $expiresAt,
                'created_at' => now(),
            ]);

            foreach ($items as $item) {
                $showSeat = $showSeats->get($item['seat_id']);
                $showSeat->update(['status' => 'reserved']);
                $booking->items()->create([
                    'ticket_type_id' => $item['ticket_type_id'],
                    'show_seat_id' => $showSeat->getKey(),
                    'price' => $reservedTypes[$item['ticket_type_id']]->price,
                    'status' => 'pending',
                ]);
            }

            if ($breakdown['loyalty_points'] > 0) {
                $loyaltyAccount->decrement('points_balance', $breakdown['loyalty_points']);
                LoyaltyTransaction::query()->create([
                    'user_id' => $user->getKey(),
                    'booking_id' => $booking->getKey(),
                    'points' => -$breakdown['loyalty_points'],
                    'transaction_type' => 'booking_redemption',
                    'created_at' => now(),
                ]);
            }

            if ($promotion) {
                PromotionUsage::query()->create([
                    'promotion_id' => $promotion->getKey(),
                    'user_id' => $user->getKey(),
                    'booking_id' => $booking->getKey(),
                    'discount_amount' => $this->pricing->fromMinorUnits($breakdown['promotion_discount']),
                    'status' => 'reserved',
                    'used_at' => now(),
                ]);
            }

            $this->recordStatusChange($booking, null, 'pending', $user->getKey(), 'Booking created.');
            if ($breakdown['total'] === 0) {
                foreach ($booking->items()->orderBy('booking_item_id')->get() as $item) {
                    $item->update(['status' => 'confirmed']);
                    $showSeats->get($item->show_seat_id)->update([
                        'status' => 'booked',
                        'held_by' => null,
                        'hold_expires_at' => null,
                    ]);
                    $item->ticket()->create([
                        'ticket_code' => (string) Str::uuid(),
                        'qr_token' => Str::random(64),
                        'checked_in' => false,
                        'status' => 'valid',
                    ]);
                }
                PromotionUsage::query()
                    ->where('booking_id', $booking->getKey())
                    ->where('status', 'reserved')
                    ->update(['status' => 'used', 'used_at' => now()]);
                $booking->update(['status' => 'confirmed', 'expires_at' => null]);
                $this->recordStatusChange($booking, 'pending', 'confirmed', null, 'No payment was due.');
            }

            $this->notifyCustomer(
                $booking,
                $booking->status === 'confirmed' ? 'booking_confirmed' : 'booking_pending',
                $booking->status === 'confirmed'
                    ? "Booking {$booking->booking_reference} is confirmed. Your tickets are ready."
                    : "Booking {$booking->booking_reference} is reserved. Complete payment before it expires.",
            );

            return ['booking' => $this->loadBooking($booking), 'created' => true];
        }, 3);
    }

    public function cancelPending(Booking $booking, User $actor): Booking
    {
        return $this->cancelBooking($booking, $actor);
    }

    public function cancelBooking(Booking $booking, User $actor, ?string $reason = null): Booking
    {
        $snapshot = Booking::query()->findOrFail($booking->getKey());
        if ($snapshot->status === 'pending') {
            $released = $this->releasePending($snapshot->getKey(), false, $actor, $reason);
            if ($released['released'] || $released['booking']->status === 'cancelled') {
                return $released['booking'];
            }
        }

        return DB::transaction(function () use ($snapshot, $actor, $reason): Booking {
            User::query()->whereKey($snapshot->user_id)->lockForUpdate()->firstOrFail();
            Show::query()->whereKey($snapshot->show_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();

            if ((string) $booking->user_id !== (string) $actor->getKey() && $actor->role !== User::ROLE_ADMIN) {
                throw new BookingConflictException('You cannot cancel this booking.');
            }
            if ($booking->status === 'cancelled' && $booking->cancellations()->exists()) {
                return $this->loadBooking($booking);
            }
            if ($booking->status !== 'confirmed') {
                throw new BookingConflictException('This booking cannot be cancelled.');
            }

            $show = Show::query()->whereKey($booking->show_id)->firstOrFail();
            $minimumNoticeHours = $booking->cancellation_minimum_notice_hours
                ?? config('cinema.cancellation.minimum_notice_hours', 2);
            $startsAt = $show->show_date->copy()->setTimeFromTimeString($show->start_time);
            if (! $startsAt->isFuture() || $startsAt->lessThan(now()->addHours($minimumNoticeHours))) {
                throw new BookingConflictException('Bookings can only be cancelled before the minimum notice period.');
            }

            $items = $booking->items()->orderBy('booking_item_id')->get();
            if ($items->isEmpty() || $items->pluck('show_seat_id')->unique()->count() !== $items->count()) {
                throw new BookingConflictException('The booking items are invalid.');
            }

            $ticketCounts = $items->countBy('ticket_type_id')->sortKeys();
            $ticketTypes = TicketType::query()
                ->whereIn('type_id', $ticketCounts->keys())
                ->orderBy('type_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('type_id');
            if ($ticketTypes->count() !== $ticketCounts->count()) {
                throw new BookingConflictException('The booking ticket inventory could not be restored.');
            }

            $showSeats = ShowSeat::query()
                ->whereIn('show_seat_id', $items->pluck('show_seat_id'))
                ->orderBy('show_seat_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('show_seat_id');
            if ($showSeats->count() !== $items->count()) {
                throw new BookingConflictException('The booking seats could not be restored.');
            }

            $tickets = collect();
            foreach ($items as $item) {
                $showSeat = $showSeats->get($item->show_seat_id);
                $ticket = $item->ticket()->lockForUpdate()->first();
                if (! $ticket || $ticket->checked_in || $ticket->status !== 'valid' || $showSeat->status !== 'booked') {
                    throw new BookingConflictException('A booking ticket or seat can no longer be cancelled.');
                }
                $tickets->push($ticket);
            }

            $paidPayments = Payment::query()
                ->where('booking_id', $booking->getKey())
                ->where('status', 'paid')
                ->whereNotNull('paid_at')
                ->orderBy('payment_id')
                ->lockForUpdate()
                ->get();
            if ($paidPayments->count() > 1) {
                throw new BookingConflictException('The booking has multiple paid payments and cannot be refunded automatically.');
            }
            $payment = $paidPayments->first();
            $paymentCents = $payment ? $this->pricing->toMinorUnits($payment->amount) : 0;
            if (
                ($paymentCents > 0 && $paymentCents !== $this->pricing->toMinorUnits($booking->total_amount))
                || ($paymentCents === 0 && $this->pricing->toMinorUnits($booking->total_amount) !== 0)
            ) {
                throw new BookingConflictException('The booking payment does not match its stored total.');
            }

            $paidCents = max(0, $paymentCents + $this->reschedulingAdjustmentCents($booking));
            $feeCents = $this->cancellationFeeCents($booking, $paidCents);
            $refundCents = max(0, $paidCents - $feeCents);
            $refundMode = config('cinema.cancellation.refund_mode', 'wallet');
            if (! in_array($refundMode, ['wallet', 'simulated'], true)) {
                throw new BookingConflictException('The configured refund mode is invalid.');
            }

            $promotionUsage = PromotionUsage::query()
                ->where('booking_id', $booking->getKey())
                ->lockForUpdate()
                ->first();
            $loyaltyAccount = null;
            if (
                config('cinema.cancellation.restore_redeemed_loyalty', true)
                && $booking->loyalty_points_redeemed > 0
            ) {
                $loyaltyAccount = LoyaltyAccount::query()
                    ->where('user_id', $booking->user_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            foreach ($ticketCounts as $typeId => $quantity) {
                $ticketType = $ticketTypes->get($typeId);
                if ($ticketType->quantity_remaining + $quantity > $ticketType->quantity_total) {
                    throw new BookingConflictException('The booking ticket inventory cannot be restored safely.');
                }
                $ticketType->increment('quantity_remaining', $quantity);
            }
            foreach ($items as $index => $item) {
                $item->update(['status' => 'cancelled']);
                $tickets->get($index)->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                $showSeats->get($item->show_seat_id)->update([
                    'status' => 'available',
                    'held_by' => null,
                    'hold_expires_at' => null,
                ]);
            }

            if ($loyaltyAccount) {
                $loyaltyAccount->increment('points_balance', $booking->loyalty_points_redeemed);
                LoyaltyTransaction::query()->create([
                    'user_id' => $booking->user_id,
                    'booking_id' => $booking->getKey(),
                    'points' => $booking->loyalty_points_redeemed,
                    'transaction_type' => 'booking_cancellation_release',
                    'created_at' => now(),
                ]);
            }
            $promotionUsage?->update(['status' => 'released']);
            $booking->update(['status' => 'cancelled', 'expires_at' => null]);

            $cancellation = Cancellation::query()->create([
                'booking_id' => $booking->getKey(),
                'requested_by' => $actor->getKey(),
                'reason' => $reason,
                'fee_amount' => $this->pricing->fromMinorUnits($feeCents),
                'refund_amount' => $this->pricing->fromMinorUnits($refundCents),
                'status' => 'processed',
                'created_at' => now(),
                'processed_at' => now(),
            ]);

            if ($refundCents > 0) {
                $refund = Refund::query()->create([
                    'booking_id' => $booking->getKey(),
                    'payment_id' => $payment?->getKey(),
                    'amount' => $this->pricing->fromMinorUnits($refundCents),
                    'reason' => $reason ?: 'Booking cancellation refund.',
                    'status' => 'processed',
                    'processed_at' => now(),
                ]);
                if ($refundMode === 'wallet') {
                    $wallet = Wallet::query()->where('user_id', $booking->user_id)->lockForUpdate()->first();
                    if (! $wallet) {
                        $wallet = Wallet::query()->create([
                            'user_id' => $booking->user_id,
                            'balance' => '0.00',
                            'updated_at' => now(),
                        ]);
                    }
                    $wallet->balance = $this->pricing->fromMinorUnits(
                        $this->pricing->toMinorUnits($wallet->balance) + $refundCents,
                    );
                    $wallet->updated_at = now();
                    $wallet->save();
                    WalletTransaction::query()->create([
                        'wallet_id' => $wallet->getKey(),
                        'booking_id' => $booking->getKey(),
                        'transaction_type' => 'refund',
                        'amount' => $this->pricing->fromMinorUnits($refundCents),
                        'reference' => 'refund:'.$refund->getKey(),
                        'status' => 'completed',
                        'created_at' => now(),
                    ]);
                }
            }

            $this->recordStatusChange($booking, 'confirmed', 'cancelled', $actor->getKey(), 'Booking cancelled.');
            $this->notifyCustomer(
                $booking,
                'booking_cancelled',
                "Booking {$booking->booking_reference} was cancelled. Refund amount: {$booking->currency} ".
                    $this->pricing->fromMinorUnits($refundCents).'.',
            );

            return $this->loadBooking($booking);
        }, 3);
    }

    public function expirePendingBookings(?int $showId = null): int
    {
        $count = 0;
        Booking::query()
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->when($showId, fn ($query) => $query->where('show_id', $showId))
            ->orderBy('booking_id')
            ->chunkById(100, function (Collection $rows) use (&$count): void {
                foreach ($rows as $booking) {
                    if ($this->releasePending($booking->getKey(), true, null)['released']) {
                        $count++;
                    }
                }
            }, 'booking_id');

        return $count;
    }

    /**
     * Call only after a payment provider's callback has been verified.
     */
    public function confirmPaidBooking(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking): Booking {
            $snapshot = Booking::query()->findOrFail($booking->getKey());
            User::query()->whereKey($snapshot->user_id)->lockForUpdate()->firstOrFail();
            $show = Show::query()->whereKey($snapshot->show_id)->lockForUpdate()->firstOrFail();
            $lockedBooking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status === 'confirmed') {
                return $this->loadBooking($lockedBooking);
            }
            if (! $show->isBookable()) {
                throw new BookingConflictException('This show is not accepting booking confirmations.');
            }
            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->expires_at
                || ! $lockedBooking->expires_at->isFuture()
            ) {
                throw new BookingConflictException('This booking cannot be confirmed.');
            }

            $paidPayments = Payment::query()
                ->where('booking_id', $lockedBooking->getKey())
                ->where('status', 'paid')
                ->whereNotNull('paid_at')
                ->orderBy('payment_id')
                ->lockForUpdate()
                ->get();
            if ($paidPayments->count() !== 1) {
                throw new BookingConflictException('Exactly one paid payment is required to confirm this booking.');
            }
            $payment = $paidPayments->first();
            if (
                $this->pricing->toMinorUnits($payment->amount) !== $this->pricing->toMinorUnits($lockedBooking->total_amount)
                || ($payment->currency !== null && $payment->currency !== $lockedBooking->currency)
            ) {
                throw new BookingConflictException('The payment amount or currency does not match the booking.');
            }

            $promotionUsage = PromotionUsage::query()
                ->where('booking_id', $lockedBooking->getKey())
                ->where('status', 'reserved')
                ->lockForUpdate()
                ->first();
            if ($lockedBooking->promotion_id && ! $promotionUsage) {
                throw new BookingConflictException('The promotion reservation is no longer valid.');
            }
            if ($promotionUsage) {
                if (
                    $this->pricing->toMinorUnits($promotionUsage->discount_amount)
                    !== $this->pricing->toMinorUnits($lockedBooking->promotion_discount)
                ) {
                    throw new BookingConflictException('The promotion amount no longer matches the booking.');
                }
                $promotionUsage->update([
                    'status' => 'used',
                    'used_at' => now(),
                ]);
            }

            $items = $lockedBooking->items()->orderBy('booking_item_id')->get();
            if ($items->isEmpty() || $items->pluck('show_seat_id')->unique()->count() !== $items->count()) {
                throw new BookingConflictException('The booking items are invalid.');
            }

            $subtotal = $items->sum(fn (BookingItem $item): int => $this->pricing->toMinorUnits($item->price));
            $expectedTotal = $subtotal
                - $this->pricing->toMinorUnits($lockedBooking->promotion_discount)
                - $this->pricing->toMinorUnits($lockedBooking->loyalty_discount)
                + $this->pricing->toMinorUnits($lockedBooking->booking_fee);
            if (
                $this->pricing->toMinorUnits($lockedBooking->promotion_discount) < 0
                || $this->pricing->toMinorUnits($lockedBooking->loyalty_discount) < 0
                || $this->pricing->toMinorUnits($lockedBooking->booking_fee) < 0
                || $this->pricing->toMinorUnits($lockedBooking->promotion_discount)
                    + $this->pricing->toMinorUnits($lockedBooking->loyalty_discount) > $subtotal
                ||
                $subtotal !== $this->pricing->toMinorUnits($lockedBooking->subtotal)
                || $expectedTotal !== $this->pricing->toMinorUnits($lockedBooking->total_amount)
                || ! preg_match('/^[A-Z]{3}$/', (string) $lockedBooking->currency)
            ) {
                throw new BookingConflictException('The booking price breakdown is inconsistent.');
            }

            $ticketCounts = $items->countBy('ticket_type_id')->sortKeys();
            $ticketTypes = TicketType::query()
                ->whereIn('type_id', $ticketCounts->keys())
                ->orderBy('type_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('type_id');
            if ($ticketTypes->count() !== $ticketCounts->count()) {
                throw new BookingConflictException('One or more reserved ticket categories are unavailable.');
            }
            foreach ($ticketTypes as $ticketType) {
                if ((string) $ticketType->show_id !== (string) $lockedBooking->show_id) {
                    throw new BookingConflictException('A reserved ticket category no longer belongs to this show.');
                }
                $allocated = $ticketType->bookingItems()
                    ->whereNotIn('status', ['cancelled', 'expired', 'refunded'])
                    ->count();
                if ($ticketType->quantity_total < $allocated + $ticketType->quantity_remaining) {
                    throw new BookingConflictException('Reserved ticket inventory is inconsistent.');
                }
            }

            $showSeats = ShowSeat::query()
                ->whereIn('show_seat_id', $items->pluck('show_seat_id'))
                ->orderBy('seat_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('show_seat_id');
            if ($showSeats->count() !== $items->count()) {
                throw new BookingConflictException('One or more reserved seats no longer exist.');
            }
            foreach ($items as $item) {
                $showSeat = $showSeats->get($item->show_seat_id);
                if (
                    $showSeat->status !== 'reserved'
                    || (string) $showSeat->held_by !== (string) $lockedBooking->user_id
                    || ! $showSeat->hold_expires_at
                    || ! $showSeat->hold_expires_at->isFuture()
                ) {
                    throw new BookingConflictException('One or more seat reservations have expired.');
                }
            }

            foreach ($items as $item) {
                if ($item->ticket()->exists()) {
                    throw new BookingConflictException('A ticket has already been issued for a booking item.');
                }
                $item->update(['status' => 'confirmed']);
                $showSeats->get($item->show_seat_id)->update([
                    'status' => 'booked',
                    'held_by' => null,
                    'hold_expires_at' => null,
                ]);
                $item->ticket()->create([
                    'ticket_code' => (string) Str::uuid(),
                    'qr_token' => Str::random(64),
                    'checked_in' => false,
                    'status' => 'valid',
                ]);
            }

            $lockedBooking->update(['status' => 'confirmed', 'expires_at' => null]);
            $this->recordStatusChange($lockedBooking, 'pending', 'confirmed', null, 'Payment confirmed.');
            $this->notifyCustomer(
                $lockedBooking,
                'booking_confirmed',
                "Booking {$lockedBooking->booking_reference} is confirmed. Your tickets are ready.",
            );

            return $this->loadBooking($lockedBooking);
        }, 3);
    }

    /**
     * @return array{booking: Booking, released: bool}
     */
    private function releasePending(
        int|string $bookingId,
        bool $expired,
        ?User $actor,
        ?string $reason = null,
    ): array
    {
        $snapshot = Booking::query()->findOrFail($bookingId);

        return DB::transaction(function () use ($snapshot, $expired, $actor, $reason): array {
            User::query()->whereKey($snapshot->user_id)->lockForUpdate()->firstOrFail();
            Show::query()->whereKey($snapshot->show_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();

            if ($actor && $actor->role !== User::ROLE_ADMIN && (string) $booking->user_id !== (string) $actor->getKey()) {
                throw new BookingConflictException('You cannot cancel this booking.');
            }
            if ($booking->status !== 'pending') {
                return ['booking' => $this->loadBooking($booking), 'released' => false];
            }

            $newStatus = $expired || ! $booking->expires_at || $booking->expires_at->isPast()
                ? 'expired'
                : 'cancelled';
            $pendingPayments = Payment::query()
                ->where('booking_id', $booking->getKey())
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();
            foreach ($pendingPayments as $payment) {
                $payment->update(['status' => 'cancelled']);
            }
            if ($booking->promotion_id) {
                Promotion::query()->whereKey($booking->promotion_id)->lockForUpdate()->firstOrFail();
            }
            $promotionUsage = PromotionUsage::query()
                ->where('booking_id', $booking->getKey())
                ->lockForUpdate()
                ->first();
            $loyaltyAccount = null;
            if ($booking->loyalty_points_redeemed > 0) {
                $loyaltyAccount = LoyaltyAccount::query()
                    ->where('user_id', $booking->user_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
            $items = $booking->items()->orderBy('booking_item_id')->get();
            if ($items->isEmpty()) {
                throw new BookingConflictException('The booking has no items to release.');
            }

            $quantities = $items->groupBy('ticket_type_id')->map->count()->sortKeys();
            $types = TicketType::query()
                ->whereIn('type_id', $quantities->keys())
                ->orderBy('type_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('type_id');
            if ($types->count() !== $quantities->count()) {
                throw new BookingConflictException('The reserved ticket inventory could not be restored.');
            }

            $showSeats = ShowSeat::query()
                ->whereIn('show_seat_id', $items->pluck('show_seat_id'))
                ->orderBy('seat_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('show_seat_id');
            if ($showSeats->count() !== $items->count()) {
                throw new BookingConflictException('The reserved seats could not be restored.');
            }
            foreach ($items as $item) {
                $showSeat = $showSeats->get($item->show_seat_id);
                if (
                    $showSeat->status !== 'reserved'
                    || (string) $showSeat->held_by !== (string) $booking->user_id
                ) {
                    throw new BookingConflictException('A reserved seat is no longer owned by this booking.');
                }
            }

            foreach ($quantities as $typeId => $quantity) {
                $types->get($typeId)->increment('quantity_remaining', $quantity);
            }
            if ($loyaltyAccount) {
                $loyaltyAccount->increment('points_balance', $booking->loyalty_points_redeemed);
                LoyaltyTransaction::query()->create([
                    'user_id' => $booking->user_id,
                    'booking_id' => $booking->getKey(),
                    'points' => $booking->loyalty_points_redeemed,
                    'transaction_type' => 'booking_release',
                    'created_at' => now(),
                ]);
            }
            $promotionUsage?->update(['status' => 'released']);
            foreach ($items as $item) {
                $item->update(['status' => $newStatus]);
                $showSeats->get($item->show_seat_id)->update([
                    'status' => 'available',
                    'held_by' => null,
                    'hold_expires_at' => null,
                ]);
            }

            $booking->update(['status' => $newStatus, 'expires_at' => null]);
            if ($actor) {
                Cancellation::query()->create([
                    'booking_id' => $booking->getKey(),
                    'requested_by' => $actor->getKey(),
                    'reason' => $reason,
                    'fee_amount' => '0.00',
                    'refund_amount' => '0.00',
                    'status' => $newStatus === 'cancelled' ? 'processed' : 'expired',
                    'created_at' => now(),
                    'processed_at' => now(),
                ]);
            }
            $this->recordStatusChange(
                $booking,
                'pending',
                $newStatus,
                $actor?->getKey(),
                $newStatus === 'expired' ? 'Booking hold expired.' : 'Pending booking cancelled.',
            );
            $this->notifyCustomer(
                $booking,
                $newStatus === 'expired' ? 'booking_expired' : 'booking_cancelled',
                $newStatus === 'expired'
                    ? "Booking {$booking->booking_reference} expired and its seats were released."
                    : "Booking {$booking->booking_reference} was cancelled.",
            );

            return ['booking' => $this->loadBooking($booking), 'released' => true];
        }, 3);
    }

    private function recordStatusChange(
        Booking $booking,
        ?string $oldStatus,
        string $newStatus,
        int|string|null $changedBy,
        string $remarks,
    ): void {
        BookingStatusHistory::query()->create([
            'booking_id' => $booking->getKey(),
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'changed_by' => $changedBy,
            'remarks' => $remarks,
            'changed_at' => now(),
        ]);
    }

    private function notifyCustomer(Booking $booking, string $type, string $message): void
    {
        Notification::query()->create([
            'user_id' => $booking->user_id,
            'message' => $message,
            'type' => $type,
            'is_read' => false,
            'sent_at' => now(),
        ]);
    }

    private function cancellationFeeCents(Booking $booking, int $paidCents): int
    {
        if ($paidCents === 0 || ! $booking->cancellation_fee_type) {
            return 0;
        }

        $feeValue = $this->pricing->toMinorUnits($booking->cancellation_fee_value ?? 0);
        if (
            $feeValue < 0
            || (in_array($booking->cancellation_fee_type, ['percentage', 'percent'], true) && $feeValue > 10000)
        ) {
            throw new BookingConflictException('The booking cancellation fee policy is invalid.');
        }
        $feeCents = match ($booking->cancellation_fee_type) {
            'fixed', 'amount' => $feeValue,
            'percentage', 'percent' => intdiv($paidCents * $feeValue + 5000, 10000),
            'none' => 0,
            default => throw new BookingConflictException('The booking cancellation fee policy is invalid.'),
        };

        return min($paidCents, max(0, $feeCents));
    }

    private function reschedulingAdjustmentCents(Booking $booking): int
    {
        return ReschedulingRequest::query()
            ->where('booking_id', $booking->getKey())
            ->where('status', 'processed')
            ->get(['price_difference'])
            ->sum(fn (ReschedulingRequest $request): int => $this->pricing->toMinorUnits($request->price_difference));
    }

    private function loadBooking(Booking $booking): Booking
    {
        return $booking->load(
            'items.ticketType',
            'items.showSeat.seat',
            'items.ticket',
            'show',
            'promotion',
            'promotionUsages',
            'cancellationPolicy',
            'payments',
            'cancellations',
            'refunds',
            'statusHistory',
        );
    }

    private function lockAndValidatePromotion(?string $code, User $user): ?Promotion
    {
        if ($code === null || $code === '') {
            return null;
        }

        $promotion = Promotion::query()
            ->whereRaw('UPPER(code) = ?', [strtoupper($code)])
            ->lockForUpdate()
            ->first();
        $today = now()->toDateString();

        if (
            ! $promotion
            || $promotion->status !== 'active'
            || $promotion->start_date->toDateString() > $today
            || $promotion->expiry_date->toDateString() < $today
        ) {
            throw new BookingConflictException('The promotion code is not valid for this checkout.');
        }

        $activeUsages = PromotionUsage::query()
            ->where('promotion_id', $promotion->getKey())
            ->where(function ($query) {
                $query->where('status', 'used')
                    ->orWhere(function ($reserved) {
                        $reserved->where('status', 'reserved')
                            ->whereHas('booking', fn ($booking) => $booking
                                ->where('status', 'pending')
                                ->where('expires_at', '>', now()));
                    });
            });
        if ($promotion->usage_limit !== null && (clone $activeUsages)->count() >= $promotion->usage_limit) {
            throw new BookingConflictException('The promotion usage limit has been reached.');
        }

        if (
            config('cinema.checkout.promotion_once_per_user')
            && (clone $activeUsages)->where('user_id', $user->getKey())->exists()
        ) {
            throw new BookingConflictException('This promotion has already been used by your account.');
        }

        return $promotion;
    }
}
