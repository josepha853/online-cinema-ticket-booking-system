<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Feedback;
use App\Models\FraudFlag;
use App\Models\Payment;
use App\Models\TicketCheckin;
use App\Models\WalletTransaction;
use Database\Seeders\CinemaRwandaSeeder;
use Database\Seeders\CinemaWorkflowDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoWorkflowSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_workflows_create_relational_records_and_are_repeatable(): void
    {
        $this->seed(CinemaRwandaSeeder::class);
        $this->seed(CinemaWorkflowDemoSeeder::class);

        $walletBooking = Booking::query()
            ->where('idempotency_key', 'workflow-demo-wallet-promo-booking-v1')
            ->firstOrFail();
        $groupBooking = Booking::query()
            ->where('idempotency_key', 'workflow-demo-group-card-booking-v1')
            ->firstOrFail();
        $cashBooking = Booking::query()
            ->where('idempotency_key', 'workflow-demo-cash-booking-v1')
            ->firstOrFail();
        $cancellationBooking = Booking::query()
            ->where('idempotency_key', 'workflow-demo-cancellation-booking-v1')
            ->firstOrFail();

        $this->assertSame('confirmed', $walletBooking->status);
        $this->assertSame('RWANDACINEMA', $walletBooking->promotion_code);
        $this->assertSame('confirmed', $groupBooking->status);
        $this->assertSame(500, $groupBooking->loyalty_points_redeemed);
        $this->assertSame('confirmed', $cashBooking->status);
        $this->assertSame('cancelled', $cancellationBooking->status);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $groupBooking->getKey(),
            'method' => 'card',
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $cashBooking->getKey(),
            'method' => 'cash',
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('cancellations', [
            'booking_id' => $cancellationBooking->getKey(),
            'status' => 'processed',
        ]);
        $this->assertDatabaseHas('fraud_flags', [
            'flag_type' => 'repeated_payment_failures',
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('tickets', [
            'checked_in' => true,
        ]);
        $this->assertDatabaseHas('ticket_checkins', ['result' => 'accepted']);
        $this->assertTrue(
            \App\Models\AuditLog::query()
                ->where('action', 'ticket.checkin_accepted')
                ->where('details->credential_type', 'qr_payload')
                ->exists(),
        );
        $this->assertDatabaseHas('wallet_transactions', ['transaction_type' => 'top_up']);
        $this->assertSame(1, Feedback::query()->count());

        $counts = [
            Booking::query()->count(),
            Payment::query()->count(),
            TicketCheckin::query()->count(),
            FraudFlag::query()->count(),
            WalletTransaction::query()->count(),
            Feedback::query()->count(),
        ];

        $this->seed(CinemaWorkflowDemoSeeder::class);

        $this->assertSame($counts, [
            Booking::query()->count(),
            Payment::query()->count(),
            TicketCheckin::query()->count(),
            FraudFlag::query()->count(),
            WalletTransaction::query()->count(),
            Feedback::query()->count(),
        ]);
    }
}
