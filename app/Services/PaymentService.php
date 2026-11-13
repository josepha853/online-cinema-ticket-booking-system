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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly CheckoutPricing $pricing,
    ) {}

    /**
     * Create an idempotent payment intent using only the amount stored on the booking.
     *
     * @return array{payment: Payment, created: bool}
     */
    public function createPending(
        User $actor,
        Booking $booking,
        string $method,
        string $idempotencyKey,
        ?string $payerPhone = null,
    ): array {
        $requestHash = hash('sha256', json_encode([
            'method' => $method,
            'payer_phone' => $payerPhone,
        ], JSON_THROW_ON_ERROR));
        $providerReference = in_array($method, ['mtn_momo', 'airtel_money'], true)
            ? (string) Str::uuid()
            : null;

        return DB::transaction(function () use (
            $actor,
            $booking,
            $method,
            $idempotencyKey,
            $payerPhone,
            $providerReference,
            $requestHash,
        ): array {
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
                if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                    throw new BookingConflictException('This payment idempotency key was already used for a different request.');
                }
                if (
                    $existing->status === 'pending'
                    && (
                        $lockedBooking->status !== 'pending'
                        || ! $lockedBooking->expires_at
                        || ! $lockedBooking->expires_at->isFuture()
                        || ! $show->isBookable()
                    )
                ) {
                    throw new BookingConflictException('This payment intent has expired with its booking.');
                }

                return ['payment' => $existing, 'created' => false];
            }

            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->expires_at
                || ! $lockedBooking->expires_at->isFuture()
                || ! $show->isBookable()
            ) {
                throw new BookingConflictException('This booking is no longer payable.');
            }

            if (Payment::query()->where('booking_id', $lockedBooking->getKey())->where('status', 'paid')->exists()) {
                throw new BookingConflictException('A payment has already been completed for this booking.');
            }
            if (Payment::query()->where('booking_id', $lockedBooking->getKey())->where('status', 'pending')->exists()) {
                throw new BookingConflictException('A payment attempt is already pending for this booking.');
            }

            if (in_array($method, ['mtn_momo', 'airtel_money'], true)) {
                $paymentDeadline = now()->addMinutes(config('cinema.mobile_payment_hold_minutes'));
                $maximumDeadline = $lockedBooking->created_at
                    ->copy()
                    ->addMinutes(config('cinema.mobile_payment_hold_minutes') * 2);
                $paymentDeadline = $paymentDeadline->min($maximumDeadline);

                if ($paymentDeadline->greaterThan($lockedBooking->expires_at)) {
                    $lockedBooking->update(['expires_at' => $paymentDeadline]);
                    ShowSeat::query()
                        ->whereIn('show_seat_id', $lockedBooking->items()->pluck('show_seat_id'))
                        ->where('status', 'reserved')
                        ->update(['hold_expires_at' => $paymentDeadline]);
                }
            }

            $payment = Payment::query()->create([
                'booking_id' => $lockedBooking->getKey(),
                'payment_reference' => $providerReference,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'method' => $method,
                'payer_phone' => $payerPhone,
                'amount' => $lockedBooking->total_amount,
                'currency' => $lockedBooking->currency,
                'status' => 'pending',
            ]);

            return ['payment' => $payment, 'created' => true];
        }, 3);
    }

    /**
     * Call only after a payment provider's failure response has been verified.
     */
    public function recordVerifiedFailure(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment): Payment {
            $snapshot = Payment::query()->findOrFail($payment->getKey());
            $bookingSnapshot = Booking::query()->findOrFail($snapshot->booking_id);
            User::query()->whereKey($bookingSnapshot->user_id)->lockForUpdate()->firstOrFail();
            Show::query()->whereKey($bookingSnapshot->show_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($bookingSnapshot->getKey())->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === 'failed') {
                return $lockedPayment;
            }
            if ($lockedPayment->status !== 'pending' || $booking->status !== 'pending') {
                throw new BookingConflictException('This payment failure cannot be recorded.');
            }

            $failedAt = now();
            $lockedPayment->update([
                'status' => 'failed',
                'failed_at' => $failedAt,
            ]);
            AuditLog::query()->create([
                'user_id' => null,
                'action' => 'payment.provider_failure',
                'target_table' => 'payments',
                'target_id' => (string) $lockedPayment->getKey(),
                'details' => [
                    'booking_id' => (string) $booking->getKey(),
                    'method' => $lockedPayment->method,
                    'result' => 'failed',
                ],
                'created_at' => $failedAt,
            ]);

            return $lockedPayment->refresh();
        }, 3);
    }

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
     * Complete a clearly identified no-charge payment for local coursework and tests only.
     *
     * @return array{payment: Payment, booking: Booking, created: bool}
     */
    public function payWithDemo(User $actor, Booking $booking, string $idempotencyKey): array
    {
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            throw new BookingConflictException('Demo payments are only available in local and testing environments.');
        }

        $requestHash = hash('sha256', json_encode(['method' => 'demo'], JSON_THROW_ON_ERROR));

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
                    || $existing->method !== 'demo'
                    || $existing->status !== 'paid'
                ) {
                    throw new BookingConflictException('This demo payment request cannot be retried.');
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
                Payment::query()->where('booking_id', $lockedBooking->getKey())->where('status', 'paid')->exists()
            ) {
                throw new BookingConflictException('A payment has already been completed for this booking.');
            }
            if (
                Payment::query()->where('booking_id', $lockedBooking->getKey())->where('status', 'pending')->exists()
            ) {
                throw new BookingConflictException('A payment attempt is already pending for this booking.');
            }

            $paidAt = now();
            $payment = Payment::query()->create([
                'booking_id' => $lockedBooking->getKey(),
                'payment_reference' => 'demo-payment-'.Str::uuid(),
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'method' => 'demo',
                'amount' => $lockedBooking->total_amount,
                'currency' => $lockedBooking->currency,
                'status' => 'paid',
                'paid_at' => $paidAt,
            ]);

            AuditLog::query()->create([
                'user_id' => $user->getKey(),
                'action' => 'payment.demo_completed',
                'target_table' => 'payments',
                'target_id' => (string) $payment->getKey(),
                'details' => [
                    'booking_id' => (string) $lockedBooking->getKey(),
                    'result' => 'demo',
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

    /**
     * Call only after verifying the payment provider's signature and transaction status.
     */
    public function confirmVerifiedPayment(
        Payment $payment,
        string $providerReference,
        string|int|float $providerAmount,
        string $providerCurrency,
    ): Booking
    {
        if ($providerReference === '' || strlen($providerReference) > 255) {
            throw new BookingConflictException('The provider payment reference is invalid.');
        }

        return DB::transaction(function () use ($payment, $providerReference, $providerAmount, $providerCurrency): Booking {
            $paymentSnapshot = Payment::query()->findOrFail($payment->getKey());
            $snapshot = Booking::query()->findOrFail($paymentSnapshot->booking_id);
            User::query()->whereKey($snapshot->user_id)->lockForUpdate()->firstOrFail();
            Show::query()->whereKey($snapshot->show_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()->whereKey($paymentSnapshot->getKey())->lockForUpdate()->firstOrFail();

            if (
                $this->pricing->toMinorUnits($providerAmount) !== $this->pricing->toMinorUnits($booking->total_amount)
                || $providerCurrency !== $booking->currency
                || $this->pricing->toMinorUnits($lockedPayment->amount) !== $this->pricing->toMinorUnits($booking->total_amount)
                || ($lockedPayment->currency !== null && $lockedPayment->currency !== $booking->currency)
            ) {
                throw new BookingConflictException('The verified payment amount or currency does not match the booking.');
            }

            if ($lockedPayment->status === 'paid') {
                if ($lockedPayment->payment_reference !== $providerReference) {
                    throw new BookingConflictException('This payment was already confirmed with a different provider reference.');
                }

                return $this->bookings->confirmPaidBooking($booking);
            }
            if ($lockedPayment->status !== 'pending' || $booking->status !== 'pending') {
                throw new BookingConflictException('This payment cannot be confirmed.');
            }
            if (
                Payment::query()
                    ->where('payment_reference', $providerReference)
                    ->where('payment_id', '!=', $lockedPayment->getKey())
                    ->exists()
            ) {
                throw new BookingConflictException('The provider payment reference has already been used.');
            }

            $lockedPayment->update([
                'payment_reference' => $providerReference,
                'status' => 'paid',
                'paid_at' => now(),
                'currency' => $booking->currency,
            ]);

            return $this->bookings->confirmPaidBooking($booking);
        }, 3);
    }
}
