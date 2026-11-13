<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\BookingStatusHistory;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ReschedulingPolicy;
use App\Models\ReschedulingRequest;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\TicketType;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class ReschedulingService
{
    public function __construct(private readonly CheckoutPricing $pricing) {}

    /**
     * @param  array<int, array{seat_id: int|string, ticket_type_id: int|string}>  $items
     * @return array{booking: Booking, request: ReschedulingRequest, created: bool}
     */
    public function reschedule(
        Booking $bookingSnapshot,
        User $actor,
        int|string $newShowId,
        array $items,
        string $idempotencyKey,
        ?string $reason = null,
    ): array {
        $items = collect($items)
            ->map(fn (array $item): array => [
                'seat_id' => (int) $item['seat_id'],
                'ticket_type_id' => (int) $item['ticket_type_id'],
            ])
            ->sortBy(fn (array $item): string => sprintf('%012d:%012d', $item['ticket_type_id'], $item['seat_id']))
            ->values()
            ->all();
        $requestHash = hash('sha256', json_encode([
            'new_show_id' => (int) $newShowId,
            'items' => $items,
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use (
            $bookingSnapshot,
            $actor,
            $newShowId,
            $items,
            $idempotencyKey,
            $reason,
            $requestHash,
        ): array {
            $snapshot = Booking::query()->findOrFail($bookingSnapshot->getKey());
            $user = User::query()->whereKey($snapshot->user_id)->lockForUpdate()->firstOrFail();
            if ((string) $snapshot->user_id !== (string) $actor->getKey() && $actor->role !== User::ROLE_ADMIN) {
                throw new BookingConflictException('You cannot reschedule this booking.');
            }
            $existing = ReschedulingRequest::query()
                ->where('booking_id', $snapshot->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                    throw new BookingConflictException('This idempotency key was already used for a different rescheduling request.');
                }

                return [
                    'booking' => $this->loadBooking($snapshot),
                    'request' => $existing->load('oldShow', 'newShow'),
                    'created' => false,
                ];
            }

            $showIds = collect([$snapshot->show_id, $newShowId])->unique()->sort()->values();
            $shows = Show::query()
                ->whereIn('show_id', $showIds)
                ->orderBy('show_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('show_id');
            if ($shows->count() !== 2) {
                throw new BookingConflictException('The source or target show is unavailable.');
            }

            $booking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();
            $existing = ReschedulingRequest::query()
                ->where('booking_id', $booking->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                    throw new BookingConflictException('This idempotency key was already used for a different rescheduling request.');
                }

                return [
                    'booking' => $this->loadBooking($booking),
                    'request' => $existing->load('oldShow', 'newShow'),
                    'created' => false,
                ];
            }

            if ((string) $booking->user_id !== (string) $actor->getKey() && $actor->role !== User::ROLE_ADMIN) {
                throw new BookingConflictException('You cannot reschedule this booking.');
            }
            if ($booking->status !== 'confirmed' || (string) $booking->show_id === (string) $newShowId) {
                throw new BookingConflictException('This booking cannot be rescheduled to the selected show.');
            }

            $oldShow = $shows->get($booking->show_id);
            $newShow = $shows->get($newShowId);
            if (! $newShow->isBookable() || (string) $oldShow->movie_id !== (string) $newShow->movie_id) {
                throw new BookingConflictException('The target show must be an active future show of the same movie.');
            }

            $policy = ReschedulingPolicy::query()
                ->where('status', 'active')
                ->orderByDesc('policy_id')
                ->lockForUpdate()
                ->first();
            $minimumNoticeHours = $policy?->minimum_notice_hours
                ?? config('cinema.rescheduling.minimum_notice_hours', 2);
            $oldStartsAt = $oldShow->show_date->copy()->setTimeFromTimeString($oldShow->start_time);
            if (! $oldStartsAt->isFuture() || $oldStartsAt->lessThan(now()->addHours($minimumNoticeHours))) {
                throw new BookingConflictException('Bookings can only be rescheduled before the minimum notice period.');
            }

            $bookingItems = BookingItem::query()
                ->where('booking_id', $booking->getKey())
                ->orderBy('booking_item_id')
                ->lockForUpdate()
                ->get();
            if (
                $bookingItems->isEmpty()
                || $bookingItems->count() !== count($items)
                || $bookingItems->pluck('show_seat_id')->unique()->count() !== $bookingItems->count()
            ) {
                throw new BookingConflictException('The rescheduling request must include one new seat for every booking item.');
            }

            $tickets = $bookingItems->map(fn (BookingItem $item) => $item->ticket()->lockForUpdate()->first());
            if ($tickets->contains(fn ($ticket) => ! $ticket || $ticket->status !== 'valid' || $ticket->checked_in)) {
                throw new BookingConflictException('A booking ticket can no longer be rescheduled.');
            }

            $oldTypeIds = $bookingItems->pluck('ticket_type_id')->unique()->sort()->values();
            $newTypeIds = collect($items)->pluck('ticket_type_id')->unique()->sort()->values();
            $ticketTypes = TicketType::query()
                ->whereIn('type_id', $oldTypeIds->merge($newTypeIds)->unique())
                ->orderBy('type_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('type_id');
            if ($ticketTypes->count() !== $oldTypeIds->merge($newTypeIds)->unique()->count()) {
                throw new BookingConflictException('One or more ticket categories are unavailable.');
            }
            foreach ($oldTypeIds as $typeId) {
                if ((string) $ticketTypes->get($typeId)->show_id !== (string) $oldShow->getKey()) {
                    throw new BookingConflictException('A booked ticket category no longer belongs to the source show.');
                }
            }

            $oldCategoryCounts = $bookingItems->countBy(
                fn (BookingItem $item): string => (string) $ticketTypes->get($item->ticket_type_id)->name,
            )->sortKeys();
            $newCategoryCounts = collect($items)->countBy(function (array $item) use ($ticketTypes, $newShow): string {
                $type = $ticketTypes->get($item['ticket_type_id']);
                if ((string) $type->show_id !== (string) $newShow->getKey()) {
                    throw new BookingConflictException('A ticket category does not belong to the target show.');
                }

                return (string) $type->name;
            })->sortKeys();
            if ($oldCategoryCounts->all() !== $newCategoryCounts->all()) {
                throw new BookingConflictException('Rescheduling must preserve the booking ticket categories and quantities.');
            }

            $seatIds = collect($items)->pluck('seat_id')->sort()->values();
            $newShowSeats = ShowSeat::query()
                ->where('show_id', $newShow->getKey())
                ->whereIn('seat_id', $seatIds)
                ->orderBy('seat_id')
                ->lockForUpdate()
                ->with('seat')
                ->get()
                ->keyBy('seat_id');
            if ($newShowSeats->count() !== $seatIds->count()) {
                throw new BookingConflictException('One or more seats do not belong to the target show.');
            }
            foreach ($newShowSeats as $showSeat) {
                $heldByActor = $showSeat->status === 'held'
                    && (string) $showSeat->held_by === (string) $actor->getKey()
                    && $showSeat->hold_expires_at?->isFuture();
                if (
                    ! $showSeat->seat
                    || (string) $showSeat->seat->aud_id !== (string) $newShow->aud_id
                    || ! in_array($showSeat->seat->status, ['active', 'available'], true)
                    || ($showSeat->status !== 'available' && ! $heldByActor)
                    || $showSeat->bookingItems()
                        ->whereNotIn('status', ['cancelled', 'expired', 'refunded'])
                        ->whereHas('booking', fn ($query) => $query->whereIn('status', ['pending', 'confirmed']))
                        ->exists()
                ) {
                    throw new BookingConflictException('One or more target seats are no longer available.');
                }
            }

            $targetQuantities = collect($items)->countBy('ticket_type_id')->sortKeys();
            foreach ($targetQuantities as $typeId => $quantity) {
                $targetType = $ticketTypes->get($typeId);
                if ($targetType->quantity_remaining < $quantity) {
                    throw new BookingConflictException('There are not enough tickets remaining for the target show.');
                }
            }

            $oldItems = [];
            $newItems = [];
            $priceDifferenceCents = 0;
            $remainingItems = $bookingItems->groupBy(
                fn (BookingItem $item): string => (string) $ticketTypes->get($item->ticket_type_id)->name,
            );
            foreach ($items as $requestedItem) {
                $newType = $ticketTypes->get($requestedItem['ticket_type_id']);
                $category = (string) $newType->name;
                $oldItem = $remainingItems->get($category)?->shift();
                if (! $oldItem) {
                    throw new BookingConflictException('The target ticket categories do not match the booking.');
                }
                $oldType = $ticketTypes->get($oldItem->ticket_type_id);
                $oldSeat = $oldItem->showSeat()->firstOrFail();
                $priceDifferenceCents += $this->pricing->toMinorUnits($newType->price)
                    - $this->pricing->toMinorUnits($oldType->price);
                $oldItems[] = [
                    'booking_item_id' => $oldItem->getKey(),
                    'seat_id' => $oldSeat->seat_id,
                    'ticket_type_id' => $oldType->getKey(),
                    'ticket_type_name' => $oldType->name,
                    'ticket_list_price' => $oldType->price,
                    'paid_price' => $oldItem->price,
                ];
                $newItems[] = [
                    'booking_item_id' => $oldItem->getKey(),
                    'seat_id' => $requestedItem['seat_id'],
                    'ticket_type_id' => $newType->getKey(),
                    'ticket_type_name' => $newType->name,
                    'ticket_list_price' => $newType->price,
                    'paid_price' => $oldItem->price,
                ];
            }

            $paidPayments = Payment::query()
                ->where('booking_id', $booking->getKey())
                ->where('status', 'paid')
                ->whereNotNull('paid_at')
                ->orderBy('payment_id')
                ->lockForUpdate()
                ->get();
            if (
                $this->pricing->toMinorUnits($booking->total_amount) > 0
                && (
                    $paidPayments->count() !== 1
                    || $this->pricing->toMinorUnits($paidPayments->first()->amount)
                        !== $this->pricing->toMinorUnits($booking->total_amount)
                )
            ) {
                throw new BookingConflictException('The booking must have a matching paid payment before it can be rescheduled.');
            }
            $paidPayment = $paidPayments->first();
            $netPaidCents = ($paidPayment ? $this->pricing->toMinorUnits($paidPayment->amount) : 0)
                + $this->reschedulingAdjustmentCents($booking);
            if ($netPaidCents < 0) {
                throw new BookingConflictException('The booking rescheduling financial history is inconsistent.');
            }
            if ($priceDifferenceCents < 0) {
                $priceDifferenceCents = -min(abs($priceDifferenceCents), $netPaidCents);
            }

            $request = ReschedulingRequest::query()->create([
                'booking_id' => $booking->getKey(),
                'requested_by' => $actor->getKey(),
                'old_show_id' => $oldShow->getKey(),
                'new_show_id' => $newShow->getKey(),
                'policy_id' => $policy?->getKey(),
                'policy_name' => $policy?->policy_name,
                'minimum_notice_hours' => $minimumNoticeHours,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'old_items' => $oldItems,
                'new_items' => $newItems,
                'price_difference' => $this->pricing->fromMinorUnits($priceDifferenceCents),
                'reason' => $reason,
                'status' => 'processed',
                'created_at' => now(),
                'processed_at' => now(),
            ]);

            if ($priceDifferenceCents > 0) {
                $wallet = Wallet::query()->where('user_id', $booking->user_id)->lockForUpdate()->first();
                if (! $wallet || $this->pricing->toMinorUnits($wallet->balance) < $priceDifferenceCents) {
                    throw new BookingConflictException('The wallet balance is insufficient to pay the rescheduling price difference.');
                }
                $wallet->balance = $this->pricing->fromMinorUnits(
                    $this->pricing->toMinorUnits($wallet->balance) - $priceDifferenceCents,
                );
                $wallet->updated_at = now();
                $wallet->save();
                WalletTransaction::query()->create([
                    'wallet_id' => $wallet->getKey(),
                    'booking_id' => $booking->getKey(),
                    'transaction_type' => 'rescheduling_charge',
                    'amount' => $this->pricing->fromMinorUnits(-$priceDifferenceCents),
                    'reference' => 'reschedule:'.$request->getKey(),
                    'status' => 'completed',
                    'created_at' => now(),
                ]);
            } elseif ($priceDifferenceCents < 0) {
                $refundCents = abs($priceDifferenceCents);
                $refundMode = config('cinema.cancellation.refund_mode', 'wallet');
                if (! in_array($refundMode, ['wallet', 'simulated'], true)) {
                    throw new BookingConflictException('The configured refund mode is invalid.');
                }
                $refund = Refund::query()->create([
                    'booking_id' => $booking->getKey(),
                    'payment_id' => $paidPayment?->getKey(),
                    'amount' => $this->pricing->fromMinorUnits($refundCents),
                    'reason' => 'Rescheduling price difference.',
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
                        'transaction_type' => 'rescheduling_refund',
                        'amount' => $this->pricing->fromMinorUnits($refundCents),
                        'reference' => 'refund:'.$refund->getKey(),
                        'status' => 'completed',
                        'created_at' => now(),
                    ]);
                }
            }

            $oldTypeCounts = $bookingItems->countBy('ticket_type_id')->sortKeys();
            foreach ($oldTypeCounts as $typeId => $quantity) {
                $oldType = $ticketTypes->get($typeId);
                if ($oldType->quantity_remaining + $quantity > $oldType->quantity_total) {
                    throw new BookingConflictException('The source show ticket inventory cannot be restored safely.');
                }
                $oldType->increment('quantity_remaining', $quantity);
            }
            foreach ($targetQuantities as $typeId => $quantity) {
                $ticketTypes->get($typeId)->decrement('quantity_remaining', $quantity);
            }

            foreach ($newItems as $newItem) {
                $bookingItem = $bookingItems->firstWhere('booking_item_id', $newItem['booking_item_id']);
                $oldShowSeat = ShowSeat::query()->whereKey($bookingItem->show_seat_id)->lockForUpdate()->firstOrFail();
                if ($oldShowSeat->status !== 'booked') {
                    throw new BookingConflictException('A source seat is no longer reserved by this booking.');
                }
                $newShowSeat = $newShowSeats->get($newItem['seat_id']);
                $oldShowSeat->update([
                    'status' => 'available',
                    'held_by' => null,
                    'hold_expires_at' => null,
                ]);
                $newShowSeat->update([
                    'status' => 'booked',
                    'held_by' => null,
                    'hold_expires_at' => null,
                ]);
                $bookingItem->update([
                    'ticket_type_id' => $newItem['ticket_type_id'],
                    'show_seat_id' => $newShowSeat->getKey(),
                ]);
            }
            $booking->update(['show_id' => $newShow->getKey()]);
            BookingStatusHistory::query()->create([
                'booking_id' => $booking->getKey(),
                'old_status' => 'confirmed',
                'new_status' => 'confirmed',
                'changed_by' => $actor->getKey(),
                'remarks' => 'Booking rescheduled from show '.$oldShow->getKey().' to show '.$newShow->getKey().'.',
                'changed_at' => now(),
            ]);

            return [
                'booking' => $this->loadBooking($booking),
                'request' => $request->load('oldShow', 'newShow'),
                'created' => true,
            ];
        }, 3);
    }

    private function loadBooking(Booking $booking): Booking
    {
        return $booking->load(
            'show.movie',
            'items.ticketType',
            'items.showSeat.seat',
            'items.ticket',
            'payments',
            'refunds',
            'walletTransactions',
            'statusHistory',
        );
    }

    private function reschedulingAdjustmentCents(Booking $booking): int
    {
        return ReschedulingRequest::query()
            ->where('booking_id', $booking->getKey())
            ->where('status', 'processed')
            ->get(['price_difference'])
            ->sum(fn (ReschedulingRequest $request): int => $this->pricing->toMinorUnits($request->price_difference));
    }
}
