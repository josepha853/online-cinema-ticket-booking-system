<?php

namespace Tests\Feature;

use App\Models\BookingItem;
use App\Models\Show;
use App\Models\TicketType;
use App\Models\User;
use App\Services\TicketInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShowSchedulingTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_end_time_is_calculated_and_overnight_overlap_is_detected(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $existing = Show::query()->firstOrFail();
        $showDate = now()->addDays(3)->toDateString();

        $showId = $this->postJson('/api/v1/admin/shows', [
            'movie_id' => $existing->movie_id,
            'aud_id' => $existing->aud_id,
            'show_type' => '2D',
            'show_date' => $showDate,
            'start_time' => '23:00:00',
            'language' => 'English',
        ])->assertCreated()
            ->assertJsonPath('data.end_time', '01:15:00')
            ->json('data.show_id');

        $this->postJson('/api/v1/admin/shows', [
            'movie_id' => $existing->movie_id,
            'aud_id' => $existing->aud_id,
            'show_type' => '2D',
            'show_date' => now()->addDays(4)->toDateString(),
            'start_time' => '00:30:00',
            'language' => 'English',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('start_time');

        $this->assertSame(
            '01:15:00',
            Show::query()->findOrFail($showId)->end_time
        );
    }

    public function test_client_cannot_override_the_calculated_show_end_time(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $existing = Show::query()->firstOrFail();

        $this->postJson('/api/v1/admin/shows', [
            'movie_id' => $existing->movie_id,
            'aud_id' => $existing->aud_id,
            'show_type' => '2D',
            'show_date' => now()->addDays(3)->toDateString(),
            'start_time' => '17:00:00',
            'end_time' => '19:00:00',
            'language' => 'English',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('end_time');
    }

    public function test_ticket_inventory_is_reserved_atomically_without_going_negative(): void
    {
        $this->seed();
        $ticketType = TicketType::query()->firstOrFail();

        $reserved = app(TicketInventory::class)->reserve($ticketType, 3);
        $this->assertSame(37, $reserved->quantity_remaining);

        try {
            app(TicketInventory::class)->reserve($ticketType, 38);
            $this->fail('An over-capacity reservation should be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('ticket_types', [
                'type_id' => $ticketType->getKey(),
                'quantity_remaining' => 37,
            ]);
        }
    }

    public function test_cancelled_shows_cannot_accept_ticket_inventory_changes(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $show->update(['status' => 'cancelled']);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->postJson('/api/v1/admin/ticket-types', [
            'show_id' => $show->getKey(),
            'name' => 'Late ticket',
            'price' => 5000,
            'quantity_total' => 10,
            'quantity_remaining' => 10,
        ])->assertStatus(409);
    }

    public function test_ticket_price_and_allocated_inventory_are_preserved_after_booking_items_exist(): void
    {
        $this->seed();
        $ticketType = TicketType::query()->firstOrFail();
        $show = $ticketType->show;
        $user = User::factory()->create();
        $booking = $show->bookings()->create([
            'user_id' => $user->getKey(),
            'booking_reference' => 'HISTORY-PRICE-0001',
            'total_amount' => 5000,
            'status' => 'confirmed',
            'created_at' => now(),
        ]);
        BookingItem::query()->create([
            'booking_id' => $booking->getKey(),
            'ticket_type_id' => $ticketType->getKey(),
            'price' => $ticketType->price,
            'status' => 'confirmed',
        ]);
        $ticketType->update(['quantity_remaining' => 39]);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->patchJson("/api/v1/admin/ticket-types/{$ticketType->getKey()}", [
            'price' => 6000,
        ])->assertStatus(409);

        $this->patchJson("/api/v1/admin/ticket-types/{$ticketType->getKey()}", [
            'quantity_total' => 39,
            'quantity_remaining' => 39,
        ])->assertStatus(409);

        $this->assertDatabaseHas('booking_items', [
            'booking_item_id' => $booking->items()->value('booking_item_id'),
            'price' => 5000,
        ]);
    }
}
