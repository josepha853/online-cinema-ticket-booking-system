<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly CheckoutPricing $pricing,
    ) {}

    /**
     * @return array{payment: Payment, booking: Booking, wallet_balance: string, created: bool}
     */
    public function payWithWallet(User $actor, Booking $booking, string $idempotencyKey): array
    {
        $requestHash = hash('sha256', json_encode(['method' => 'wallet'], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $booking, $idempotencyKey, $requestHash): array {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            $snapshot = Booking::query()->findOrFail($booking->getKey());
            $show = Show::query()->whereKey($snapshot->show_id)->lockForUpdate()->firstOrFail();
            $lockedBooking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();

            if (
                $user->status !== 'active'
                || $user->role !== User::ROLE_CUSTOMER
                || (string) $lockedBooking->user_id !== (string) $user->getKey()
            ) {
                throw new BookingConflictException('This account cannot pay for the booking.');
            }

            $payment = Payment::query()
                ->where('booking_id', $lockedBooking->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($payment) {
                if (
                    ! hash_equals((string) $payment->request_hash, $requestHash)
                    || $payment->method !== 'wallet'
                ) {
                    throw new BookingConflictException('This payment idempotency key was already used for a different request.');
                }

                if ($payment->status === 'paid') {
                    if (! $payment->paid_at || ! $payment->payment_reference) {
                        throw new BookingConflictException('The wallet payment record is incomplete.');
                    }

                    $wallet = Wallet::query()
                        ->where('user_id', $user->getKey())
                        ->lockForUpdate()
                        ->first();
                    if (! $wallet) {
                        throw new BookingConflictException('The wallet for this payment is unavailable.');
                    }

                    $confirmedBooking = $lockedBooking->status === 'confirmed'
                        ? $this->bookings->confirmPaidBooking($lockedBooking)
                        : $lockedBooking;

                    return [
                        'payment' => $payment,
                        'booking' => $confirmedBooking,
                        'wallet_balance' => (string) $wallet->balance,
                        'created' => false,
                    ];
                }

                if ($payment->status !== 'pending') {
                    throw new BookingConflictException('This wallet payment cannot be retried.');
                }
            }

            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->expires_at
                || ! $lockedBooking->expires_at->isFuture()
                || ! $show->isBookable()
            ) {
                throw new BookingConflictException('This booking is no longer payable.');
            }

            if (
                Payment::query()
                    ->where('booking_id', $lockedBooking->getKey())
                    ->where('status', 'paid')
                    ->exists()
            ) {
                throw new BookingConflictException('A payment has already been completed for this booking.');
            }

            $pendingPayments = Payment::query()
                ->where('booking_id', $lockedBooking->getKey())
                ->where('status', 'pending');
            if ($payment) {
                $pendingPayments->where('payment_id', '!=', $payment->getKey());
            }
            if ($pendingPayments->exists()) {
                throw new BookingConflictException('A payment attempt is already pending for this booking.');
            }

            $amountCents = $this->pricing->toMinorUnits($lockedBooking->total_amount);
            if ($amountCents <= 0) {
                throw new BookingConflictException('This booking does not require a wallet payment.');
            }

            $wallet = Wallet::query()
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();
            if (! $wallet) {
                throw new BookingConflictException('The wallet balance is insufficient.');
            }

            $balanceCents = $this->pricing->toMinorUnits($wallet->balance);
            if ($balanceCents < $amountCents) {
                throw new BookingConflictException('The wallet balance is insufficient.');
            }

            $payment ??= Payment::query()->create([
                'booking_id' => $lockedBooking->getKey(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'method' => 'wallet',
                'amount' => $lockedBooking->total_amount,
                'currency' => $lockedBooking->currency,
                'status' => 'pending',
            ]);

            $wallet->balance = $this->pricing->fromMinorUnits($balanceCents - $amountCents);
            $wallet->updated_at = now();
            $wallet->save();

            $paymentReference = 'wallet-payment-'.$payment->getKey();
            $payment->update([
                'payment_reference' => $paymentReference,
                'status' => 'paid',
                'paid_at' => now(),
                'currency' => $lockedBooking->currency,
            ]);

            WalletTransaction::query()->create([
                'wallet_id' => $wallet->getKey(),
                'booking_id' => $lockedBooking->getKey(),
                'transaction_type' => 'booking_payment',
                'amount' => $this->pricing->fromMinorUnits($amountCents),
                'reference' => $paymentReference,
                'status' => 'completed',
            ]);

            $confirmedBooking = $this->bookings->confirmPaidBooking($lockedBooking);

            return [
                'payment' => $payment->refresh(),
                'booking' => $confirmedBooking,
                'wallet_balance' => (string) $wallet->balance,
                'created' => true,
            ];
        }, 3);
    }

    /**
     * Simulate an instant card approval without receiving or storing card details.
     *
     * @return array{payment: Payment, booking: Booking, created: bool}
     */
    public function payWithSimulatedCard(User $actor, Booking $booking, string $idempotencyKey): array
    {
        return $this->completeSimulatedCardPayment($actor, $booking, $idempotencyKey);
    }

    public function cashPickupDeadline(Show $show): ?Carbon
    {
        $startsAt = $show->show_date->copy()->setTimeFromTimeString($show->start_time);
        $deadline = $startsAt->copy()->subMinutes(30);

        return $startsAt->greaterThanOrEqualTo(now()->addHour()) && $deadline->isFuture()
            ? $deadline
            : null;
    }

    /**
     * @return array{payment: Payment, booking: Booking, created: bool}
     */
    public function reserveForCashPickup(User $actor, Booking $booking, string $idempotencyKey): array
    {
        $requestHash = hash('sha256', json_encode(['method' => 'cash'], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $booking, $idempotencyKey, $requestHash): array {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            $snapshot = Booking::query()->findOrFail($booking->getKey());
            $show = Show::query()->whereKey($snapshot->show_id)->lockForUpdate()->firstOrFail();
            $lockedBooking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();

            if (
                $user->status !== 'active'
                || $user->role !== User::ROLE_CUSTOMER
                || (string) $lockedBooking->user_id !== (string) $user->getKey()
            ) {
                throw new BookingConflictException('This account cannot pay for the booking.');
            }

            $existing = Payment::query()
                ->where('booking_id', $lockedBooking->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (
                    ! hash_equals((string) $existing->request_hash, $requestHash)
                    || $existing->method !== 'cash'
                ) {
                    throw new BookingConflictException('This cash reservation key was already used for a different request.');
                }

                return [
                    'payment' => $existing,
                    'booking' => $lockedBooking->load('show.movie', 'items.ticketType', 'items.showSeat.seat', 'items.ticket', 'payments'),
                    'created' => false,
                ];
            }

            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->expires_at
                || ! $lockedBooking->expires_at->isFuture()
                || ! $show->isBookable()
            ) {
                throw new BookingConflictException('This booking is no longer available for a cash reservation.');
            }

            $deadline = $this->cashPickupDeadline($show);
            if (! $deadline) {
                throw new BookingConflictException('Pay at Counter is available only when the show starts at least one hour from now.');
            }

            if (
                Payment::query()->where('booking_id', $lockedBooking->getKey())->where('status', 'paid')->exists()
            ) {
                throw new BookingConflictException('A payment has already been completed for this booking.');
            }
            if (
                Payment::query()
                    ->where('booking_id', $lockedBooking->getKey())
                    ->where('status', 'pending')
                    ->exists()
            ) {
                throw new BookingConflictException('A payment attempt is already pending for this booking.');
            }

            $showSeatIds = $lockedBooking->items()->pluck('show_seat_id');
            $showSeats = ShowSeat::query()
                ->where('show_id', $show->getKey())
                ->whereIn('show_seat_id', $showSeatIds)
                ->lockForUpdate()
                ->get();
            if (
                $showSeatIds->isEmpty()
                || $showSeats->count() !== $showSeatIds->count()
                || $showSeats->contains(fn (ShowSeat $seat): bool => $seat->status !== 'reserved'
                    || (string) $seat->held_by !== (string) $user->getKey())
            ) {
                throw new BookingConflictException('One or more reserved seats are no longer available for this booking.');
            }

            $lockedBooking->update(['expires_at' => $deadline]);
            ShowSeat::query()
                ->whereIn('show_seat_id', $showSeatIds)
                ->where('status', 'reserved')
                ->update(['hold_expires_at' => $deadline]);

            $payment = Payment::query()->create([
                'booking_id' => $lockedBooking->getKey(),
                'payment_reference' => 'cash-reservation-'.Str::uuid(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'method' => 'cash',
                'amount' => $lockedBooking->total_amount,
                'currency' => $lockedBooking->currency,
                'status' => 'pending',
            ]);

            AuditLog::query()->create([
                'user_id' => $user->getKey(),
                'action' => 'payment.cash_reserved',
                'target_table' => 'payments',
                'target_id' => (string) $payment->getKey(),
                'details' => [
                    'booking_id' => (string) $lockedBooking->getKey(),
                    'cash_deadline' => $deadline->toIso8601String(),
                ],
                'created_at' => now(),
            ]);

            return [
                'payment' => $payment,
                'booking' => $lockedBooking->refresh()->load(
                    'show.movie',
                    'items.ticketType',
                    'items.showSeat.seat',
                    'items.ticket',
                    'payments',
                ),
                'created' => true,
            ];
        }, 3);
    }

    /**
     * @return array{payment: Payment, booking: Booking, created: bool}
     */
    private function completeSimulatedCardPayment(
        User $actor,
        Booking $booking,
        string $idempotencyKey,
    ): array {
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            throw new BookingConflictException('Simulated card payments are only available in local and testing environments.');
        }

        $requestHash = hash('sha256', json_encode(['method' => 'card'], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $booking, $idempotencyKey, $requestHash): array {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            $snapshot = Booking::query()->findOrFail($booking->getKey());
            $show = Show::query()->whereKey($snapshot->show_id)->lockForUpdate()->firstOrFail();
            $lockedBooking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();

            if (
                $user->status !== 'active'
                || $user->role !== User::ROLE_CUSTOMER
                || (string) $lockedBooking->user_id !== (string) $user->getKey()
            ) {
                throw new BookingConflictException('This account cannot pay for the booking.');
            }

            $existing = Payment::query()
                ->where('booking_id', $lockedBooking->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (
                    ! hash_equals((string) $existing->request_hash, $requestHash)
                    || $existing->method !== 'card'
                    || $existing->status !== 'paid'
                ) {
                    throw new BookingConflictException('This simulated card payment request cannot be retried.');
                }

                return [
                    'payment' => $existing,
                    'booking' => $this->bookings->confirmPaidBooking($lockedBooking),
                    'created' => false,
                ];
            }

            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->expires_at
                || ! $lockedBooking->expires_at->isFuture()
                || ! $show->isBookable()
            ) {
                throw new BookingConflictException('This booking is no longer payable.');
            }

            if (
                Payment::query()->where('booking_id', $lockedBooking->getKey())->whereIn('status', ['paid', 'pending'])->exists()
            ) {
                throw new BookingConflictException('A payment attempt already exists for this booking.');
            }

            $paidAt = now();
            $payment = Payment::query()->create([
                'booking_id' => $lockedBooking->getKey(),
                'payment_reference' => 'card-payment-'.Str::uuid(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'method' => 'card',
                'amount' => $lockedBooking->total_amount,
                'currency' => $lockedBooking->currency,
                'status' => 'paid',
                'paid_at' => $paidAt,
            ]);

            AuditLog::query()->create([
                'user_id' => $user->getKey(),
                'action' => 'payment.card_simulated',
                'target_table' => 'payments',
                'target_id' => (string) $payment->getKey(),
                'details' => [
                    'booking_id' => (string) $lockedBooking->getKey(),
                    'result' => 'simulated_approval',
                    'real_money_charged' => false,
                ],
                'created_at' => $paidAt,
            ]);

            return [
                'payment' => $payment,
                'booking' => $this->bookings->confirmPaidBooking($lockedBooking),
                'created' => true,
            ];
        }, 3);
    }

}
