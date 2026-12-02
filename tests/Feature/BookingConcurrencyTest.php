<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\AuditLog;
use App\Models\CancellationPolicy;
use App\Models\LoyaltyAccount;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Seat;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Exceptions\BookingConflictException;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Services\TicketQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_creation_is_atomic_idempotent_and_reserves_price_and_inventory(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);

        $this->hold($show, [$seatId])->assertCreated();
        $response = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'booking-request-0001'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_amount', '5000.00');

        $bookingId = $response->json('data.booking_id');
        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'booking-request-0001'])
            ->assertOk()
            ->assertJsonPath('data.booking_id', $bookingId);

        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId + 1, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'booking-request-0001'])->assertStatus(409);

        $this->assertSame(39, $ticketType->fresh()->quantity_remaining);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('booking_items', 1);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'reserved',
            'held_by' => $customer->getKey(),
        ]);
        $this->assertNotNull(Booking::query()->findOrFail($bookingId)->expires_at);
    }

    public function test_group_booking_failure_rolls_back_ticket_inventory_and_keeps_all_seats_unchanged(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatIds = Seat::query()->where('aud_id', $show->aud_id)->orderBy('seat_id')->limit(2)->pluck('seat_id')->all();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);
        $this->hold($show, [$seatIds[0]])->assertCreated();

        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [
                ['seat_id' => $seatIds[0], 'ticket_type_id' => $ticketType->getKey()],
                ['seat_id' => $seatIds[1], 'ticket_type_id' => $ticketType->getKey()],
            ],
        ], ['Idempotency-Key' => 'atomic-group-request-1'])->assertStatus(409);

        $this->assertSame(40, $ticketType->fresh()->quantity_remaining);
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatIds[0],
            'status' => 'held',
            'held_by' => $customer->getKey(),
        ]);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatIds[1],
            'status' => 'available',
        ]);
    }

    public function test_cancellation_and_expiry_restore_seats_and_ticket_inventory(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatIds = Seat::query()->where('aud_id', $show->aud_id)->orderBy('seat_id')->limit(2)->pluck('seat_id')->all();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);

        $this->hold($show, [$seatIds[0], $seatIds[1]])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [
                ['seat_id' => $seatIds[0], 'ticket_type_id' => $ticketType->getKey()],
                ['seat_id' => $seatIds[1], 'ticket_type_id' => $ticketType->getKey()],
            ],
        ], ['Idempotency-Key' => 'cancel-expire-request-1'])
            ->assertCreated()
            ->json('data.booking_id');

        $paymentId = $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cancel-pending-payment-1'])
            ->assertCreated()
            ->json('data.payment.payment_id');
        $this->deleteJson("/api/v1/bookings/{$bookingId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('payments', [
            'payment_id' => $paymentId,
            'status' => 'cancelled',
        ]);
        $this->assertSame(40, $ticketType->fresh()->quantity_remaining);

        $this->hold($show, [$seatIds[0]])->assertCreated();
        $secondBookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatIds[0], 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'expiry-request-00001'])
            ->assertCreated()
            ->json('data.booking_id');

        $this->travel(11)->minutes();
        $this->assertSame(1, app(BookingService::class)->expirePendingBookings());
        $this->assertDatabaseHas('bookings', [
            'booking_id' => $secondBookingId,
            'status' => 'expired',
        ]);
        $this->assertSame(40, $ticketType->fresh()->quantity_remaining);
        $this->assertSame(2, ShowSeat::query()->whereIn('seat_id', $seatIds)->where('status', 'available')->count());
        $this->travelBack();
    }

    public function test_paid_confirmation_issues_one_ticket_per_item_and_is_idempotent(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);
        $this->hold($show, [$seatId])->assertCreated();

        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'paid-booking-request-1'])
            ->assertCreated()
            ->json('data.booking_id');
        $booking = Booking::query()->findOrFail($bookingId);

        try {
            app(BookingService::class)->confirmPaidBooking($booking);
            $this->fail('A booking without a paid payment must not be confirmed.');
        } catch (BookingConflictException) {
            $this->assertDatabaseCount('tickets', 0);
        }

        $headers = ['Idempotency-Key' => 'payment-intent-request-1'];
        $paymentResponse = $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'card',
        ], $headers)
            ->assertCreated()
            ->assertJsonPath('data.payment.amount', '5000.00')
            ->assertJsonPath('data.payment.currency', 'RWF')
            ->assertJsonPath('data.payment.method', 'card')
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.booking.status', 'confirmed');
        $paymentId = $paymentResponse->json('data.payment.payment_id');

        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'card',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.payment.payment_id', $paymentId);
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'wallet',
        ], ['Idempotency-Key' => 'payment-intent-request-2'])->assertStatus(409);
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'card',
            'amount' => 1,
        ], ['Idempotency-Key' => 'payment-intent-request-3'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertDatabaseHas('payments', ['payment_id' => $paymentId, 'method' => 'card', 'status' => 'paid']);
        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'booked',
            'held_by' => null,
        ]);
    }

    public function test_wallet_payment_deducts_funds_confirms_booking_and_is_idempotent(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $customer->wallet()->create([
            'balance' => '6000.00',
            'updated_at' => now(),
        ]);
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('data.balance', '6000.00')
            ->assertJsonPath('data.currency', 'RWF');
        $this->getJson('/api/v1/wallet/transactions')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->hold($show, [$seatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'wallet-booking-request-1'])
            ->assertCreated()
            ->json('data.booking_id');

        $paymentRequest = [
            'method' => 'wallet',
        ];
        $headers = ['Idempotency-Key' => 'wallet-payment-request-1'];
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", $paymentRequest, $headers)
            ->assertCreated()
            ->assertJsonPath('data.payment.method', 'wallet')
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.booking.status', 'confirmed')
            ->assertJsonPath('data.wallet_balance', '1000.00');

        $this->postJson("/api/v1/bookings/{$bookingId}/payments", $paymentRequest, $headers)
            ->assertOk()
            ->assertJsonPath('data.booking.status', 'confirmed')
            ->assertJsonPath('data.wallet_balance', '1000.00');

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $customer->wallet()->value('wallet_id'),
            'booking_id' => $bookingId,
            'transaction_type' => 'booking_payment',
            'amount' => '5000.00',
            'status' => 'completed',
        ]);
        $this->getJson('/api/v1/wallet/transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking.booking_reference', Booking::query()->findOrFail($bookingId)->booking_reference);
        $this->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('data.balance', '1000.00');
    }

    public function test_only_supported_payment_methods_are_exposed_and_legacy_methods_are_rejected(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);

        $options = $this->getJson("/api/v1/payment-options?show_id={$show->getKey()}")->assertOk();
        $this->assertEqualsCanonicalizing(['card_enabled', 'cash_enabled'], array_keys($options->json('data')));
        $this->assertTrue($options->json('data.card_enabled'));
        $this->hold($show, [$seatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'legacy-method-booking-1'])
            ->assertCreated()
            ->json('data.booking_id');

        Http::fake();
        foreach (['demo', 'mobile_money', 'mtn_momo', 'airtel_money'] as $index => $method) {
            $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
                'method' => $method,
            ], ['Idempotency-Key' => 'legacy-payment-'.$index.'-key'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('method');
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_checkout_quote_applies_promotion_without_reserving_inventory_or_usage(): void
    {
        $this->seed();
        config([
            'cinema.checkout.booking_fee_type' => 'fixed',
            'cinema.checkout.booking_fee_value' => '300',
        ]);
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $promotion = Promotion::query()->create([
            'code' => 'QUOTE10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'start_date' => now()->subDay()->toDateString(),
            'expiry_date' => now()->addDay()->toDateString(),
            'usage_limit' => 5,
            'status' => 'active',
        ]);
        Sanctum::actingAs($customer);
        $this->hold($show, [$seatId])->assertCreated();

        $this->postJson("/api/v1/shows/{$show->getKey()}/booking-quotes", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
            'promotion_code' => 'quote10',
        ])->assertOk()
            ->assertJsonPath('data.subtotal', '5000.00')
            ->assertJsonPath('data.promotion_discount', '500.00')
            ->assertJsonPath('data.booking_fee', '300.00')
            ->assertJsonPath('data.total', '4800.00');

        $this->assertSame(40, $ticketType->fresh()->quantity_remaining);
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('promotion_usage', 0);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'held',
            'held_by' => $customer->getKey(),
        ]);
        $this->assertSame('QUOTE10', $promotion->fresh()->code);
    }

    public function test_simulated_card_payment_is_gated_and_never_accepts_card_details(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/payment-options')
            ->assertOk()
            ->assertJsonPath('data.card_enabled', true);
        $this->hold($show, [$seatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'card-booking-request-1'])
            ->assertCreated()
            ->json('data.booking_id');

        $headers = ['Idempotency-Key' => 'card-payment-request-1'];
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'card',
            'card_number' => '4242424242424242',
        ], $headers)->assertUnprocessable()
            ->assertJsonValidationErrors('card_number');
        $this->assertDatabaseCount('payments', 0);

        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'card',
        ], $headers)->assertCreated()
            ->assertJsonPath('data.payment.method', 'card')
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.booking.status', 'confirmed');

        $this->assertDatabaseHas('payments', [
            'booking_id' => $bookingId,
            'method' => 'card',
            'status' => 'paid',
        ]);
        $cardAudit = AuditLog::query()->where('action', 'payment.card_simulated')->firstOrFail();
        $this->assertFalse($cardAudit->details['real_money_charged']);
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_cash_pickup_reserves_inventory_until_cutoff_and_collection_issues_tickets(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $start = now()->addHours(2);
        $show->update([
            'show_date' => $start->toDateString(),
            'start_time' => $start->format('H:i:s'),
        ]);
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/payment-options?show_id={$show->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.cash_enabled', true);
        $this->hold($show, [$seatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'cash-booking-request-1'])
            ->assertCreated()
            ->json('data.booking_id');

        $paymentId = $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cash-payment-request-1'])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.booking.status', 'pending')
            ->json('data.payment.payment_id');

        $expectedDeadline = $start->copy()->subMinutes(30)->toDateTimeString();
        $this->assertSame($expectedDeadline, Booking::query()->findOrFail($bookingId)->expires_at->toDateTimeString());
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'reserved',
            'held_by' => $customer->getKey(),
            'hold_expires_at' => $expectedDeadline,
        ]);
        $this->assertSame(39, $ticketType->fresh()->quantity_remaining);
        $this->assertDatabaseCount('tickets', 0);

        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        Sanctum::actingAs($staff);
        $this->postJson("/api/v1/staff/cash-collections/{$paymentId}/collect")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.booking.status', 'confirmed');

        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'booked',
            'held_by' => null,
        ]);
        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->getKey(),
            'action' => 'staff.cash_collected',
            'target_id' => (string) $paymentId,
        ]);
    }

    public function test_cash_pickup_is_unavailable_inside_the_notice_window_and_expiry_releases_inventory(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $start = now()->addMinutes(45);
        $show->update([
            'show_date' => $start->toDateString(),
            'start_time' => $start->format('H:i:s'),
        ]);
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/payment-options?show_id={$show->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.cash_enabled', false);
        $this->hold($show, [$seatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'cash-window-booking-1'])
            ->assertCreated()
            ->json('data.booking_id');

        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cash-window-payment-1'])->assertStatus(409);
        $this->assertDatabaseCount('payments', 0);

        $start = now()->addHours(2);
        $show->update([
            'show_date' => $start->toDateString(),
            'start_time' => $start->format('H:i:s'),
        ]);
        $paymentId = $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cash-expiry-payment-1'])
            ->assertCreated()
            ->json('data.payment.payment_id');

        $deadline = $start->copy()->subMinutes(30);
        $this->travelTo($deadline);
        $this->assertSame(1, app(BookingService::class)->expirePendingBookings((int) $show->getKey()));
        $this->assertDatabaseHas('bookings', [
            'booking_id' => $bookingId,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('payments', [
            'payment_id' => $paymentId,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'available',
        ]);
        $this->assertSame(40, $ticketType->fresh()->quantity_remaining);
        $this->travelBack();
    }

    public function test_simulated_card_is_disabled_outside_local_and_legacy_methods_are_rejected(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);
        $this->hold($show, [$seatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'production-payment-booking-1'])
            ->assertCreated()
            ->json('data.booking_id');

        config(['app.env' => 'production']);
        $options = $this->getJson("/api/v1/payment-options?show_id={$show->getKey()}")->assertOk();
        $this->assertEqualsCanonicalizing(['card_enabled', 'cash_enabled'], array_keys($options->json('data')));
        $this->assertFalse($options->json('data.card_enabled'));
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'card',
        ], ['Idempotency-Key' => 'card-production-payment-1'])
            ->assertStatus(409);
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'demo',
        ], ['Idempotency-Key' => 'demo-production-payment-1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('method');

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $bookingId,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_wallet_payment_failures_do_not_debit_or_consume_the_idempotency_key(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $wallet = $customer->wallet()->create([
            'balance' => '4999.99',
            'updated_at' => now(),
        ]);
        Sanctum::actingAs($customer);
        $this->hold($show, [$seatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'wallet-failure-booking-1'])
            ->assertCreated()
            ->json('data.booking_id');
        $paymentRequest = ['method' => 'wallet'];
        $headers = ['Idempotency-Key' => 'wallet-failure-payment-1'];

        $this->postJson("/api/v1/bookings/{$bookingId}/payments", $paymentRequest, $headers)
            ->assertStatus(409);
        $this->assertSame('4999.99', $wallet->fresh()->balance);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseHas('bookings', [
            'booking_id' => $bookingId,
            'status' => 'pending',
        ]);

        $wallet->update(['balance' => '6000.00']);
        ShowSeat::query()->where('show_id', $show->getKey())->where('seat_id', $seatId)->update([
            'status' => 'available',
            'held_by' => null,
            'hold_expires_at' => null,
        ]);
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", $paymentRequest, $headers)
            ->assertStatus(409);
        $this->assertSame('6000.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('tickets', 0);

        ShowSeat::query()->where('show_id', $show->getKey())->where('seat_id', $seatId)->update([
            'status' => 'reserved',
            'held_by' => $customer->getKey(),
            'hold_expires_at' => Booking::query()->findOrFail($bookingId)->expires_at,
        ]);
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", $paymentRequest, $headers)
            ->assertCreated()
            ->assertJsonPath('data.booking.status', 'confirmed');

        $this->assertSame('1000.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_checkout_applies_server_pricing_and_releases_reserved_discounts_on_cancellation(): void
    {
        $this->seed();
        config([
            'cinema.checkout.allow_promotion_loyalty_stacking' => false,
            'cinema.checkout.booking_fee_type' => 'fixed',
            'cinema.checkout.booking_fee_value' => '300',
        ]);
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatIds = Seat::query()->where('aud_id', $show->aud_id)->orderBy('seat_id')->limit(2)->pluck('seat_id')->all();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $loyalty = $customer->loyaltyAccount()->create(['points_balance' => 5000]);
        $promotion = Promotion::query()->create([
            'code' => 'CINEMA10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'start_date' => now()->subDay()->toDateString(),
            'expiry_date' => now()->addDay()->toDateString(),
            'usage_limit' => 1,
            'status' => 'active',
        ]);
        CancellationPolicy::query()->create([
            'policy_name' => '24 hour cancellation',
            'minimum_notice_hours' => 24,
            'fee_type' => 'fixed',
            'fee_value' => 100,
            'status' => 'active',
        ]);
        Sanctum::actingAs($customer);
        $this->hold($show, $seatIds)->assertCreated();

        $payload = [
            'items' => [
                ['seat_id' => $seatIds[0], 'ticket_type_id' => $ticketType->getKey()],
                ['seat_id' => $seatIds[1], 'ticket_type_id' => $ticketType->getKey()],
            ],
            'promotion_code' => 'cinema10',
            'loyalty_points' => 500,
            'total_amount' => 1,
        ];
        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", $payload, [
            'Idempotency-Key' => 'priced-booking-request-1',
        ])->assertUnprocessable()->assertJsonValidationErrors('total_amount');
        $this->assertSame(5000, $loyalty->fresh()->points_balance);
        $this->assertDatabaseCount('bookings', 0);

        unset($payload['total_amount']);
        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", $payload, [
            'Idempotency-Key' => 'priced-booking-request-1',
        ])->assertStatus(409);
        $this->assertSame(40, $ticketType->fresh()->quantity_remaining);

        config(['cinema.checkout.allow_promotion_loyalty_stacking' => true]);
        $payload['loyalty_points'] = 2500;
        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", $payload, [
            'Idempotency-Key' => 'priced-booking-request-1',
        ])->assertStatus(409);
        $this->assertSame(5000, $loyalty->fresh()->points_balance);
        $payload['loyalty_points'] = 500;

        $response = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", $payload, [
            'Idempotency-Key' => 'priced-booking-request-1',
        ])->assertCreated()
            ->assertJsonPath('data.subtotal', '10000.00')
            ->assertJsonPath('data.promotion_discount', '1000.00')
            ->assertJsonPath('data.loyalty_discount', '500.00')
            ->assertJsonPath('data.booking_fee', '300.00')
            ->assertJsonPath('data.total_amount', '8800.00')
            ->assertJsonPath('data.currency', 'RWF')
            ->assertJsonPath('data.cancellation_policy_name', '24 hour cancellation');

        $bookingId = $response->json('data.booking_id');
        $this->assertSame(4500, $loyalty->fresh()->points_balance);
        $this->assertDatabaseHas('promotion_usage', [
            'promotion_id' => $promotion->getKey(),
            'booking_id' => $bookingId,
            'discount_amount' => '1000.00',
            'status' => 'reserved',
        ]);

        $this->deleteJson("/api/v1/bookings/{$bookingId}")->assertOk();
        $this->assertSame(5000, $loyalty->fresh()->points_balance);
        $this->assertDatabaseHas('promotion_usage', [
            'promotion_id' => $promotion->getKey(),
            'booking_id' => $bookingId,
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('bookings', [
            'booking_id' => $bookingId,
            'subtotal' => '10000.00',
            'total_amount' => '8800.00',
            'cancellation_minimum_notice_hours' => 24,
        ]);
    }

    public function test_promotion_expiry_and_global_usage_limit_are_enforced(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatIds = Seat::query()->where('aud_id', $show->aud_id)->orderBy('seat_id')->limit(2)->pluck('seat_id')->all();
        $firstCustomer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $secondCustomer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $promotion = Promotion::query()->create([
            'code' => 'EXPIRED10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'start_date' => now()->subDays(3)->toDateString(),
            'expiry_date' => now()->subDay()->toDateString(),
            'usage_limit' => 1,
            'status' => 'active',
        ]);

        Sanctum::actingAs($firstCustomer);
        $this->hold($show, [$seatIds[0]])->assertCreated();
        $payload = [
            'items' => [['seat_id' => $seatIds[0], 'ticket_type_id' => $ticketType->getKey()]],
            'promotion_code' => 'expired10',
        ];
        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", $payload, [
            'Idempotency-Key' => 'expired-promotion-request-1',
        ])->assertStatus(409);
        $this->assertDatabaseCount('bookings', 0);

        $promotion->update([
            'code' => 'LIMITED10',
            'expiry_date' => now()->addDay()->toDateString(),
        ]);
        $firstBookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            ...$payload,
            'promotion_code' => 'limited10',
        ], ['Idempotency-Key' => 'limited-promotion-request-1'])
            ->assertCreated()
            ->json('data.booking_id');

        Sanctum::actingAs($secondCustomer);
        $this->hold($show, [$seatIds[1]])->assertCreated();
        $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatIds[1], 'ticket_type_id' => $ticketType->getKey()]],
            'promotion_code' => 'limited10',
        ], ['Idempotency-Key' => 'limited-promotion-request-2'])->assertStatus(409);

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $firstBookingId,
            'promotion_id' => $promotion->getKey(),
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame(39, $ticketType->fresh()->quantity_remaining);
    }

    public function test_zero_payable_checkout_is_confirmed_without_a_payment_attempt(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Promotion::query()->create([
            'code' => 'FREE100',
            'discount_type' => 'fixed',
            'discount_value' => 5000,
            'start_date' => now()->subDay()->toDateString(),
            'expiry_date' => now()->addDay()->toDateString(),
            'usage_limit' => 1,
            'status' => 'active',
        ]);
        Sanctum::actingAs($customer);
        $this->hold($show, [$seatId])->assertCreated();

        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
            'promotion_code' => 'FREE100',
        ], ['Idempotency-Key' => 'free-checkout-request-1'])
            ->assertCreated()
            ->assertJsonPath('data.total_amount', '0.00')
            ->assertJsonPath('data.status', 'confirmed')
            ->json('data.booking_id');

        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseHas('promotion_usage', [
            'booking_id' => $bookingId,
            'status' => 'used',
        ]);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'booked',
        ]);
        $this->postJson("/api/v1/bookings/{$bookingId}/payments", [
            'method' => 'wallet',
        ], ['Idempotency-Key' => 'free-payment-request-1'])->assertStatus(409);
    }

    public function test_paid_cancellation_refunds_once_and_restores_tickets_seats_and_loyalty(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatIds = Seat::query()->where('aud_id', $show->aud_id)->orderBy('seat_id')->limit(2)->pluck('seat_id')->all();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $loyalty = $customer->loyaltyAccount()->create(['points_balance' => 100]);
        CancellationPolicy::query()->create([
            'policy_name' => 'Two-hour cancellation',
            'minimum_notice_hours' => 2,
            'fee_type' => 'percentage',
            'fee_value' => 10,
            'status' => 'active',
        ]);
        $booking = $this->createPaidBooking($show, $customer, $seatIds, $ticketType, 'paid-cancel-request-1', 100);

        $this->deleteJson("/api/v1/bookings/{$booking->getKey()}", [
            'reason' => 'Plans changed',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellations.0.fee_amount', '990.00')
            ->assertJsonPath('data.cancellations.0.refund_amount', '8910.00')
            ->assertJsonPath('data.refunds.0.amount', '8910.00');

        $wallet = $customer->wallet()->firstOrFail();
        $this->assertSame('8910.00', $wallet->balance);
        $this->assertSame(100, $loyalty->fresh()->points_balance);
        $this->assertSame(40, $ticketType->fresh()->quantity_remaining);
        $this->assertDatabaseCount('cancellations', 1);
        $this->assertDatabaseCount('refunds', 1);
        $this->assertDatabaseHas('tickets', [
            'booking_item_id' => $booking->items()->value('booking_item_id'),
            'status' => 'cancelled',
        ]);
        $this->assertSame(2, ShowSeat::query()->whereIn('seat_id', $seatIds)->where('status', 'available')->count());

        $this->deleteJson("/api/v1/bookings/{$booking->getKey()}")->assertOk();
        $this->assertSame('8910.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('cancellations', 1);
        $this->assertDatabaseCount('refunds', 1);
    }

    public function test_cancellation_inside_the_minimum_notice_period_is_rejected(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        CancellationPolicy::query()->create([
            'policy_name' => 'Two-hour cancellation',
            'minimum_notice_hours' => 2,
            'fee_type' => 'none',
            'fee_value' => 0,
            'status' => 'active',
        ]);
        $booking = $this->createPaidBooking($show, $customer, [$seatId], $ticketType, 'cutoff-cancel-request-1');
        $startsAt = $show->show_date->copy()->setTimeFromTimeString($show->start_time);
        $this->travelTo($startsAt->copy()->subHour());

        $this->deleteJson("/api/v1/bookings/{$booking->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Bookings can only be cancelled before the minimum notice period.');
        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->getKey(),
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseCount('cancellations', 0);
        $this->assertDatabaseCount('refunds', 0);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'booked',
        ]);

        $this->travelTo($startsAt->copy()->subHours(2));
        $this->deleteJson("/api/v1/bookings/{$booking->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->travelBack();
    }

    public function test_simulated_refunds_are_recorded_without_wallet_credit(): void
    {
        $this->seed();
        config(['cinema.cancellation.refund_mode' => 'simulated']);
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $booking = $this->createPaidBooking($show, $customer, [$seatId], $ticketType, 'simulated-refund-booking-1');

        $this->deleteJson("/api/v1/bookings/{$booking->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.cancellations.0.refund_amount', '5000.00')
            ->assertJsonPath('data.refunds.0.status', 'processed');

        $this->assertDatabaseCount('refunds', 1);
        $this->assertDatabaseCount('wallets', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_rescheduling_reserves_new_seats_and_charges_price_difference_idempotently(): void
    {
        $this->seed();
        $shows = Show::query()->orderBy('show_id')->get();
        $oldShow = $shows->firstOrFail();
        $newShow = $shows->last();
        $oldType = $oldShow->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $newType = $newShow->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $newType->update(['price' => 6000]);
        $oldSeatId = Seat::query()->where('aud_id', $oldShow->aud_id)->value('seat_id');
        $newSeatId = Seat::query()->where('aud_id', $newShow->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $wallet = $customer->wallet()->create(['balance' => 0]);
        $booking = $this->createPaidBooking($oldShow, $customer, [$oldSeatId], $oldType, 'reschedule-paid-request-1');
        $payload = [
            'show_id' => $newShow->getKey(),
            'items' => [['seat_id' => $newSeatId, 'ticket_type_id' => $newType->getKey()]],
            'reason' => 'Change of plans',
        ];

        $this->postJson("/api/v1/bookings/{$booking->getKey()}/reschedule", $payload, [
            'Idempotency-Key' => 'reschedule-request-0001',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'The wallet balance is insufficient to pay the rescheduling price difference.');
        $this->assertSame(39, $oldType->fresh()->quantity_remaining);
        $this->assertSame(40, $newType->fresh()->quantity_remaining);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $oldShow->getKey(),
            'seat_id' => $oldSeatId,
            'status' => 'booked',
        ]);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $newShow->getKey(),
            'seat_id' => $newSeatId,
            'status' => 'available',
        ]);
        $this->assertDatabaseCount('rescheduling_requests', 0);

        $wallet->update(['balance' => 1000]);
        $response = $this->postJson("/api/v1/bookings/{$booking->getKey()}/reschedule", $payload, [
            'Idempotency-Key' => 'reschedule-request-0001',
        ])->assertCreated()
            ->assertJsonPath('data.booking.show_id', $newShow->getKey())
            ->assertJsonPath('data.rescheduling_request.price_difference', '1000.00');

        $this->assertSame('0.00', $wallet->fresh()->balance);
        $this->assertSame(40, $oldType->fresh()->quantity_remaining);
        $this->assertSame(39, $newType->fresh()->quantity_remaining);
        $this->assertDatabaseHas('booking_items', [
            'booking_id' => $booking->getKey(),
            'ticket_type_id' => $newType->getKey(),
            'price' => '5000.00',
        ]);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $oldShow->getKey(),
            'seat_id' => $oldSeatId,
            'status' => 'available',
        ]);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $newShow->getKey(),
            'seat_id' => $newSeatId,
            'status' => 'booked',
        ]);

        $this->postJson("/api/v1/bookings/{$booking->getKey()}/reschedule", $payload, [
            'Idempotency-Key' => 'reschedule-request-0001',
        ])->assertOk()
            ->assertJsonPath('data.booking.show_id', $newShow->getKey());
        $this->assertSame('0.00', $wallet->fresh()->balance);

        $this->postJson("/api/v1/bookings/{$booking->getKey()}/reschedule", [
            'show_id' => $oldShow->getKey(),
            'items' => [['seat_id' => $oldSeatId, 'ticket_type_id' => $oldType->getKey()]],
        ], ['Idempotency-Key' => 'reschedule-request-0002'])
            ->assertCreated()
            ->assertJsonPath('data.rescheduling_request.price_difference', '-1000.00');
        $this->assertSame('1000.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('rescheduling_requests', 2);
        $this->assertDatabaseCount('wallet_transactions', 2);
        $this->assertDatabaseCount('refunds', 1);

        $this->deleteJson("/api/v1/bookings/{$booking->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.cancellations.0.refund_amount', '5000.00');
        $this->assertSame('6000.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('refunds', 2);
    }

    public function test_rescheduling_a_free_booking_does_not_create_a_wallet_refund(): void
    {
        $this->seed();
        $shows = Show::query()->orderBy('show_id')->get();
        $oldShow = $shows->firstOrFail();
        $newShow = $shows->last();
        $oldType = $oldShow->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $newType = $newShow->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $newType->update(['price' => 4000]);
        $oldSeatId = Seat::query()->where('aud_id', $oldShow->aud_id)->value('seat_id');
        $newSeatId = Seat::query()->where('aud_id', $newShow->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Promotion::query()->create([
            'code' => 'FREEBOOKING',
            'discount_type' => 'fixed',
            'discount_value' => 5000,
            'start_date' => now()->subDay()->toDateString(),
            'expiry_date' => now()->addDay()->toDateString(),
            'usage_limit' => 1,
            'status' => 'active',
        ]);
        Sanctum::actingAs($customer);
        $this->hold($oldShow, [$oldSeatId])->assertCreated();
        $bookingId = $this->postJson("/api/v1/shows/{$oldShow->getKey()}/bookings", [
            'items' => [['seat_id' => $oldSeatId, 'ticket_type_id' => $oldType->getKey()]],
            'promotion_code' => 'FREEBOOKING',
        ], ['Idempotency-Key' => 'free-reschedule-booking-1'])
            ->assertCreated()
            ->assertJsonPath('data.total_amount', '0.00')
            ->json('data.booking_id');

        $this->postJson("/api/v1/bookings/{$bookingId}/reschedule", [
            'show_id' => $newShow->getKey(),
            'items' => [['seat_id' => $newSeatId, 'ticket_type_id' => $newType->getKey()]],
        ], ['Idempotency-Key' => 'free-reschedule-request-1'])
            ->assertCreated()
            ->assertJsonPath('data.rescheduling_request.price_difference', '0.00');

        $this->assertDatabaseCount('refunds', 0);
        $this->assertDatabaseCount('wallets', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_ticket_qr_is_private_svg_and_only_visible_to_the_booking_owner(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $booking = $this->createPaidBooking($show, $customer, [$seatId], $ticketType, 'private-qr-booking-1');
        $ticket = Ticket::query()->whereHas('bookingItem', fn ($query) => $query
            ->where('booking_id', $booking->getKey()))->firstOrFail();
        $payload = app(TicketQrService::class)->payload($ticket);
        $this->assertStringStartsWith('cinema-ticket:v1:', $payload);
        $this->assertStringNotContainsString($customer->email, $payload);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/bookings/{$booking->getKey()}")
            ->assertOk()
            ->assertJsonMissingPath('data.items.0.ticket.qr_token');
        $response = $this->get("/api/v1/tickets/{$ticket->getKey()}/qr")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $this->assertStringContainsString('<svg', $response->getContent());

        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_CUSTOMER]));
        $this->get("/api/v1/tickets/{$ticket->getKey()}/qr")->assertForbidden();
    }

    public function test_ticket_checkin_validates_show_and_payment_and_rejects_replays(): void
    {
        $this->seed();
        $shows = Show::query()->orderBy('show_id')->get();
        $show = $shows->firstOrFail();
        $otherShow = $shows->last();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $booking = $this->createPaidBooking($show, $customer, [$seatId], $ticketType, 'checkin-booking-request-1');
        $ticket = Ticket::query()->whereHas('bookingItem', fn ($query) => $query
            ->where('booking_id', $booking->getKey()))->firstOrFail();
        $payload = app(TicketQrService::class)->payload($ticket);
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        Sanctum::actingAs($staff);

        $this->postJson('/api/v1/ticket-checkins', [
            'qr_payload' => $payload,
            'show_id' => $otherShow->getKey(),
        ])->assertStatus(409);
        $this->assertDatabaseCount('ticket_checkins', 0);
        $this->assertDatabaseCount('audit_logs', 1);
        $rejectedAudit = AuditLog::query()->firstOrFail();
        $this->assertSame('ticket.checkin_rejected', $rejectedAudit->action);
        $this->assertSame((string) $ticket->getKey(), $rejectedAudit->target_id);
        $this->assertSame('rejected', $rejectedAudit->details['result']);

        $this->postJson('/api/v1/ticket-checkins', [
            'qr_payload' => $payload,
            'show_id' => $show->getKey(),
        ])->assertCreated()
            ->assertJsonPath('data.ticket.checked_in', true)
            ->assertJsonPath('data.checkin.result', 'accepted')
            ->assertJsonMissingPath('data.ticket.qr_token');

        $this->assertDatabaseHas('ticket_checkins', [
            'ticket_id' => $ticket->getKey(),
            'staff_id' => $staff->getKey(),
            'result' => 'accepted',
        ]);
        $this->assertNotNull($ticket->fresh()->checked_in_at);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->getKey(),
            'action' => 'ticket.checkin_accepted',
            'target_table' => 'tickets',
            'target_id' => (string) $ticket->getKey(),
        ]);
        $this->postJson('/api/v1/ticket-checkins', [
            'qr_payload' => $payload,
            'show_id' => $show->getKey(),
        ])->assertStatus(409);
        $this->assertDatabaseCount('ticket_checkins', 1);
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_ticket_checkin_accepts_manual_code_and_audits_malformed_scans_without_secrets(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        Sanctum::actingAs($staff);
        $invalidPayload = 'cinema-ticket:v1:malformed-secret';

        $this->postJson('/api/v1/ticket-checkins', [
            'qr_payload' => $invalidPayload,
            'show_id' => $show->getKey(),
        ])->assertStatus(409);

        $rejectedAudit = AuditLog::query()->firstOrFail();
        $this->assertNull($rejectedAudit->target_id);
        $this->assertSame('rejected', $rejectedAudit->details['result']);
        $this->assertStringNotContainsString($invalidPayload, json_encode($rejectedAudit->details));

        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $booking = $this->createPaidBooking($show, $customer, [$seatId], $ticketType, 'manual-code-booking-1');
        $ticket = Ticket::query()->whereHas('bookingItem', fn ($query) => $query
            ->where('booking_id', $booking->getKey()))->firstOrFail();
        Sanctum::actingAs($staff);

        $this->postJson('/api/v1/ticket-checkins', [
            'ticket_code' => $ticket->ticket_code,
            'show_id' => $show->getKey(),
        ])->assertCreated()
            ->assertJsonPath('data.ticket.checked_in', true)
            ->assertJsonPath('data.checkin.result', 'accepted');

        $this->assertDatabaseCount('ticket_checkins', 1);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_ticket_checkin_rejects_cancelled_expired_and_unpaid_tickets_and_audits_them(): void
    {
        $this->seed();
        $shows = Show::query()->orderBy('show_id')->get();
        $show = $shows->firstOrFail();
        $otherShow = $shows->last();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);

        $standard = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatIds = Seat::query()->where('aud_id', $show->aud_id)->orderBy('seat_id')->limit(2)->pluck('seat_id')->all();
        $cancelledBooking = $this->createPaidBooking($show, $customer, [$seatIds[0]], $standard, 'cancelled-ticket-booking-1');
        $cancelledTicket = Ticket::query()->whereHas('bookingItem', fn ($query) => $query
            ->where('booking_id', $cancelledBooking->getKey()))->firstOrFail();
        $cancelledTicket->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        $unpaidBooking = $this->createPaidBooking($show, $customer, [$seatIds[1]], $standard, 'unpaid-ticket-booking-1');
        $unpaidTicket = Ticket::query()->whereHas('bookingItem', fn ($query) => $query
            ->where('booking_id', $unpaidBooking->getKey()))->firstOrFail();
        $unpaidBooking->payments()->update(['status' => 'pending']);

        $otherTicketType = $otherShow->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $otherSeatId = Seat::query()->where('aud_id', $otherShow->aud_id)->value('seat_id');
        $expiredBooking = $this->createPaidBooking($otherShow, $customer, [$otherSeatId], $otherTicketType, 'expired-ticket-booking-1');
        $expiredTicket = Ticket::query()->whereHas('bookingItem', fn ($query) => $query
            ->where('booking_id', $expiredBooking->getKey()))->firstOrFail();
        Sanctum::actingAs($staff);

        $this->postJson('/api/v1/ticket-checkins', [
            'qr_payload' => 'cinema-ticket:v1:'.$cancelledTicket->qr_token,
            'show_id' => $show->getKey(),
        ])->assertStatus(409);
        $this->postJson('/api/v1/ticket-checkins', [
            'ticket_code' => $unpaidTicket->ticket_code,
            'show_id' => $show->getKey(),
        ])->assertStatus(409);

        $this->travelTo($otherShow->endsAt()->addMinute());
        $this->postJson('/api/v1/ticket-checkins', [
            'qr_payload' => 'cinema-ticket:v1:'.$expiredTicket->qr_token,
            'show_id' => $otherShow->getKey(),
        ])->assertStatus(409);
        $this->travelBack();

        $this->assertDatabaseCount('ticket_checkins', 0);
        $this->assertDatabaseCount('audit_logs', 3);
        $this->assertSame(
            ['rejected', 'rejected', 'rejected'],
            AuditLog::query()->orderBy('log_id')->get()->map(fn (AuditLog $log) => $log->details['result'])->all(),
        );
    }

    public function test_customers_can_only_list_read_and_cancel_their_own_bookings(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatIds = Seat::query()->where('aud_id', $show->aud_id)->orderBy('seat_id')->limit(2)->pluck('seat_id')->all();
        $owner = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $other = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        Sanctum::actingAs($owner);
        $this->hold($show, [$seatIds[0]])->assertCreated();
        $ownerBookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatIds[0], 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'owner-booking-request-1'])->assertCreated()->json('data.booking_id');

        Sanctum::actingAs($other);
        $this->hold($show, [$seatIds[1]])->assertCreated();
        $otherBookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatIds[1], 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'other-booking-request-1'])->assertCreated()->json('data.booking_id');

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/bookings/{$ownerBookingId}")->assertOk();
        $this->getJson("/api/v1/bookings/{$otherBookingId}")->assertForbidden();
        $this->deleteJson("/api/v1/bookings/{$otherBookingId}")->assertForbidden();
    }

    public function test_cancelled_shows_cannot_confirm_a_pending_booking(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->where('name', 'Standard')->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);
        $this->hold($show, [$seatId])->assertCreated();

        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", [
            'items' => [['seat_id' => $seatId, 'ticket_type_id' => $ticketType->getKey()]],
        ], ['Idempotency-Key' => 'cancelled-show-request-1'])
            ->assertCreated()
            ->json('data.booking_id');
        $booking = Booking::query()->findOrFail($bookingId);
        $booking->payments()->create([
            'payment_reference' => 'cancelled-show-paid-'.$bookingId,
            'method' => 'test',
            'amount' => $booking->total_amount,
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        $show->update(['status' => 'cancelled']);

        try {
            app(BookingService::class)->confirmPaidBooking($booking);
            $this->fail('A cancelled show must not issue tickets.');
        } catch (BookingConflictException) {
            $this->assertDatabaseCount('tickets', 0);
            $this->assertDatabaseHas('bookings', [
                'booking_id' => $bookingId,
                'status' => 'pending',
            ]);
        }
    }

    private function hold(Show $show, array $seatIds)
    {
        return $this->postJson("/api/v1/shows/{$show->getKey()}/seat-holds", ['seat_ids' => $seatIds]);
    }

    private function createPaidBooking(
        Show $show,
        User $customer,
        array $seatIds,
        TicketType $ticketType,
        string $idempotencyKey,
        int $loyaltyPoints = 0,
    ): Booking {
        Sanctum::actingAs($customer);
        $this->hold($show, $seatIds)->assertCreated();
        $payload = [
            'items' => array_map(
                fn (int|string $seatId): array => [
                    'seat_id' => $seatId,
                    'ticket_type_id' => $ticketType->getKey(),
                ],
                $seatIds,
            ),
        ];
        if ($loyaltyPoints > 0) {
            $payload['loyalty_points'] = $loyaltyPoints;
        }
        $bookingId = $this->postJson("/api/v1/shows/{$show->getKey()}/bookings", $payload, [
            'Idempotency-Key' => $idempotencyKey,
        ])
            ->assertCreated()
            ->json('data.booking_id');
        $booking = Booking::query()->findOrFail($bookingId);
        $booking->payments()->create([
            'payment_reference' => 'test-paid-'.$bookingId,
            'method' => 'test',
            'amount' => $booking->total_amount,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        return app(BookingService::class)->confirmPaidBooking($booking);
    }
}
