<?php

namespace Database\Seeders;

use App\Exceptions\BookingConflictException;
use App\Http\Controllers\Api\StaffOperationsController;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Feedback;
use App\Models\FraudFlag;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Movie;
use App\Models\Payment;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\TicketType;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\BookingService;
use App\Services\CheckoutPricing;
use App\Services\FraudMonitoringService;
use App\Services\PaymentService;
use App\Services\ShowSeatInventory;
use App\Services\TicketCheckinService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class CinemaWorkflowDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Cinema workflow demo data was skipped outside local/testing.');

            return;
        }

        DB::transaction(function (): void {
            $customer = User::query()->where('email', 'customer@cinema-booking.test')->firstOrFail();
            $staff = User::query()->where('email', 'staff@cinema-booking.test')->firstOrFail();
            $groupCustomer = $this->demoCustomer('group@cinema-booking.test', 'Demo Group Customer');
            $cashCustomer = $this->demoCustomer('cash@cinema-booking.test', 'Demo Cash Customer');
            $cancelCustomer = $this->demoCustomer('cancellation@cinema-booking.test', 'Demo Cancellation Customer');
            $failureCustomer = $this->demoCustomer('payment-failures@cinema-booking.test', 'Demo Payment Failure Customer');

            $this->ensureWallet($customer);
            $this->ensureWallet($cancelCustomer);
            $this->ensureLoyalty($groupCustomer, 1000);
            $this->recordTopUp($customer, 'workflow-demo-wallet-topup-v1', 10000);

            $show = Show::query()
                ->where('status', 'scheduled')
                ->whereDate('show_date', '>=', now()->toDateString())
                ->whereHas('ticketTypes', fn ($query) => $query->where('name', 'Standard'))
                ->orderBy('show_date')
                ->orderBy('start_time')
                ->get()
                ->first(fn (Show $candidate): bool => $candidate->isBookable()
                    && $candidate->show_date->copy()
                        ->setTimeFromTimeString($candidate->start_time)
                        ->greaterThan(now()->addHours(3)));
            if (! $show) {
                throw new RuntimeException('No future demo show is available for the workflow scenarios.');
            }
            $standard = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();

            $bookingService = app(BookingService::class);
            $paymentService = app(PaymentService::class);
            $seatInventory = app(ShowSeatInventory::class);

            $walletBooking = $this->createBooking(
                $customer,
                $show,
                $standard,
                1,
                'workflow-demo-wallet-promo-booking-v1',
                $seatInventory,
                $bookingService,
                'RWANDACINEMA',
            );
            if ($walletBooking->status === 'pending') {
                $paymentService->payWithWallet($customer, $walletBooking, 'workflow-demo-wallet-payment-v1');
            }

            $groupBooking = $this->createBooking(
                $groupCustomer,
                $show,
                $standard,
                2,
                'workflow-demo-group-card-booking-v1',
                $seatInventory,
                $bookingService,
                null,
                500,
            );
            if ($groupBooking->status === 'pending') {
                $paymentService->payWithSimulatedCard($groupCustomer, $groupBooking, 'workflow-demo-group-card-payment-v1');
            }

            $cashBooking = $this->createBooking(
                $cashCustomer,
                $show,
                $standard,
                1,
                'workflow-demo-cash-booking-v1',
                $seatInventory,
                $bookingService,
            );
            $cashPayment = Payment::query()
                ->where('booking_id', $cashBooking->getKey())
                ->where('idempotency_key', 'workflow-demo-cash-payment-v1')
                ->first();
            if (! $cashPayment) {
                $cashPayment = $paymentService
                    ->reserveForCashPickup($cashCustomer, $cashBooking, 'workflow-demo-cash-payment-v1')['payment'];
            }
            if ($cashPayment->status === 'pending') {
                $request = Request::create('/api/v1/staff/cash-collections/'.$cashPayment->getKey().'/collect', 'POST');
                $request->setUserResolver(fn (): User => $staff);
                $response = app(StaffOperationsController::class)->collectCash(
                    $request,
                    $cashPayment,
                    $bookingService,
                );
                if ($response->getStatusCode() !== 200) {
                    throw new RuntimeException('The demo cash collection workflow did not complete.');
                }
            }

            $groupTickets = $groupBooking->fresh('items.ticket')->items
                ->pluck('ticket')
                ->filter()
                ->values();
            $groupTicketIds = $groupTickets->pluck('ticket_id');
            $qrCheckin = AuditLog::query()
                ->where('action', 'ticket.checkin_accepted')
                ->whereIn('target_id', $groupTicketIds->map(fn (int $id): string => (string) $id))
                ->where('details->credential_type', 'qr_payload')
                ->first();
            $checkins = app(TicketCheckinService::class);
            if ($qrCheckin) {
                $groupTicket = $groupTickets->firstWhere('ticket_id', (int) $qrCheckin->target_id);
                if (! $groupTicket) {
                    throw new RuntimeException('The saved QR check-in does not match a demo ticket.');
                }
            } else {
                $groupTicket = $groupTickets->first(fn ($ticket): bool => ! $ticket->checked_in);
                if (! $groupTicket) {
                    throw new RuntimeException('No unscanned demo ticket remains for QR check-in.');
                }

                $checkins->checkIn(
                    'cinema-ticket:v1:'.$groupTicket->qr_token,
                    'qr_payload',
                    $show->getKey(),
                    $staff,
                );
            }
            try {
                $checkins->checkIn(
                    'cinema-ticket:v1:'.$groupTicket->qr_token,
                    'qr_payload',
                    $show->getKey(),
                    $staff,
                );
                throw new RuntimeException('A repeated demo ticket check-in was unexpectedly accepted.');
            } catch (BookingConflictException $exception) {
                if (! str_contains($exception->getMessage(), 'already been checked in')) {
                    throw $exception;
                }
            }

            $cancellationBooking = $this->createBooking(
                $cancelCustomer,
                $show,
                $standard,
                1,
                'workflow-demo-cancellation-booking-v1',
                $seatInventory,
                $bookingService,
            );
            if ($cancellationBooking->status === 'pending') {
                $paymentService->payWithWallet(
                    $cancelCustomer,
                    $cancellationBooking,
                    'workflow-demo-cancellation-payment-v1',
                );
                $cancellationBooking->refresh();
            }
            if (
                $cancellationBooking->status === 'confirmed'
                && ! $cancellationBooking->cancellations()->exists()
            ) {
                $bookingService->cancelBooking($cancellationBooking, $cancelCustomer, 'Assessment demo cancellation and refund.');
            }

            $this->seedFailedPaymentSignals(
                $failureCustomer,
                $show,
                $standard,
                $seatInventory,
                $bookingService,
            );
            app(FraudMonitoringService::class)->scan();
            if (! FraudFlag::query()
                ->where('user_id', $failureCustomer->getKey())
                ->where('flag_type', 'repeated_payment_failures')
                ->exists()) {
                throw new RuntimeException('The repeated payment failures did not create a fraud signal.');
            }

            $this->seedPastFeedback($customer, $show);
        }, 3);
    }

    private function demoCustomer(string $email, string $name): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make(Str::random(40)),
                'role' => User::ROLE_CUSTOMER,
                'status' => User::STATUS_ACTIVE,
            ],
        );
    }

    private function ensureWallet(User $user): Wallet
    {
        $wallet = Wallet::query()->firstOrCreate(
            ['user_id' => $user->getKey()],
            ['balance' => '25000.00', 'updated_at' => now()],
        );
        WalletTransaction::query()->firstOrCreate(
            ['wallet_id' => $wallet->getKey(), 'reference' => 'workflow-demo-opening-credit'],
            [
                'transaction_type' => 'seed_credit',
                'amount' => '25000.00',
                'status' => 'completed',
                'created_at' => now(),
            ],
        );

        return $wallet;
    }

    private function ensureLoyalty(User $user, int $points): LoyaltyAccount
    {
        $account = LoyaltyAccount::query()->firstOrCreate(
            ['user_id' => $user->getKey()],
            ['points_balance' => $points, 'updated_at' => now()],
        );
        LoyaltyTransaction::query()->firstOrCreate(
            [
                'user_id' => $user->getKey(),
                'points' => $account->points_balance,
                'transaction_type' => 'seed_award',
            ],
            ['created_at' => now()],
        );

        return $account;
    }

    private function recordTopUp(User $user, string $idempotencyKey, int $amount): void
    {
        $wallet = Wallet::query()->where('user_id', $user->getKey())->lockForUpdate()->firstOrFail();
        $pricing = app(CheckoutPricing::class);
        $reference = 'workflow-demo-topup:'.hash('sha256', $idempotencyKey);
        if (WalletTransaction::query()->where('wallet_id', $wallet->getKey())->where('reference', $reference)->exists()) {
            return;
        }

        $amountCents = $pricing->toMinorUnits($amount);
        $wallet->update([
            'balance' => $pricing->fromMinorUnits($pricing->toMinorUnits($wallet->balance) + $amountCents),
            'updated_at' => now(),
        ]);
        $wallet->transactions()->create([
            'transaction_type' => 'top_up',
            'amount' => $pricing->fromMinorUnits($amountCents),
            'reference' => $reference,
            'status' => 'completed',
            'created_at' => now(),
        ]);
    }

    private function createBooking(
        User $user,
        Show $show,
        TicketType $ticketType,
        int $quantity,
        string $idempotencyKey,
        ShowSeatInventory $seatInventory,
        BookingService $bookings,
        ?string $promotionCode = null,
        int $loyaltyPoints = 0,
    ): Booking {
        $existing = Booking::query()
            ->where('user_id', $user->getKey())
            ->where('idempotency_key', $idempotencyKey)
            ->first();
        if ($existing) {
            return $existing;
        }

        $seats = ShowSeat::query()
            ->where('show_id', $show->getKey())
            ->where('status', 'available')
            ->orderBy('show_seat_id')
            ->limit($quantity)
            ->with('seat')
            ->get();
        if ($seats->count() !== $quantity) {
            throw new RuntimeException('Not enough free seats remain for the demo bookings.');
        }

        $seatIds = $seats->pluck('seat_id')->all();
        if (! $seatInventory->hold($show, $user, $seatIds)) {
            throw new RuntimeException('A demo seat could not be held.');
        }

        $items = array_map(
            fn (int $seatId): array => [
                'seat_id' => $seatId,
                'ticket_type_id' => $ticketType->getKey(),
            ],
            $seatIds,
        );

        return $bookings->createPending(
            $user,
            $show,
            $items,
            $idempotencyKey,
            $promotionCode,
            $loyaltyPoints,
        )['booking'];
    }

    private function seedFailedPaymentSignals(
        User $user,
        Show $show,
        TicketType $ticketType,
        ShowSeatInventory $seatInventory,
        BookingService $bookings,
    ): void {
        $attemptCount = max(3, (int) config('cinema.fraud.failed_payment_limit', 3));
        for ($attempt = 1; $attempt <= $attemptCount; $attempt++) {
            $key = 'workflow-demo-failed-booking-'.$attempt.'-v1';
            $booking = $this->createBooking(
                $user,
                $show,
                $ticketType,
                1,
                $key,
                $seatInventory,
                $bookings,
            );
            Payment::query()->firstOrCreate(
                [
                    'booking_id' => $booking->getKey(),
                    'idempotency_key' => 'workflow-demo-failed-payment-'.$attempt.'-v1',
                ],
                [
                    'payment_reference' => 'demo-failed-'.Str::uuid(),
                    'request_hash' => hash('sha256', 'demo-failure-'.$attempt),
                    'method' => 'card',
                    'amount' => $booking->total_amount,
                    'currency' => $booking->currency,
                    'status' => 'failed',
                    'failed_at' => now(),
                ],
            );
        }
    }

    private function seedPastFeedback(User $customer, Show $show): void
    {
        $pastDate = now()->subDay()->toDateString();
        $pastShow = Show::query()
            ->where('movie_id', $show->movie_id)
            ->where('aud_id', $show->aud_id)
            ->whereDate('show_date', $pastDate)
            ->where('start_time', '14:00:00')
            ->first();

        if (! $pastShow) {
            $pastShow = Show::query()->create([
                'movie_id' => $show->movie_id,
                'aud_id' => $show->aud_id,
                'show_type' => $show->show_type,
                'show_date' => $pastDate,
                'start_time' => '14:00:00',
                'end_time' => '16:15:00',
                'language' => $show->language,
                'status' => 'scheduled',
            ]);
        }

        $booking = Booking::query()->firstOrCreate(
            ['booking_reference' => 'DEMO-ATTENDED-'.$pastDate],
            [
                'user_id' => $customer->getKey(),
                'idempotency_key' => 'workflow-demo-attended-booking-v1',
                'request_hash' => hash('sha256', 'workflow-demo-attended-booking-v1'),
                'show_id' => $pastShow->getKey(),
                'subtotal' => '5000.00',
                'currency' => config('cinema.checkout.currency'),
                'total_amount' => '5000.00',
                'status' => 'confirmed',
                'created_at' => now()->subDays(2),
            ],
        );
        Feedback::query()->firstOrCreate(
            ['user_id' => $customer->getKey(), 'show_id' => $pastShow->getKey()],
            [
                'rating' => 5,
                'comment' => 'Demo feedback for the completed show.',
                'status' => 'pending',
                'created_at' => now(),
            ],
        );
        AuditLog::query()->firstOrCreate(
            [
                'user_id' => $customer->getKey(),
                'action' => 'feedback.demo_submitted',
                'target_table' => 'feedback',
                'target_id' => (string) Feedback::query()
                    ->where('user_id', $customer->getKey())
                    ->where('show_id', $pastShow->getKey())
                    ->value('feedback_id'),
            ],
            [
                'details' => ['booking_id' => (string) $booking->getKey()],
                'created_at' => now(),
            ],
        );
    }
}
