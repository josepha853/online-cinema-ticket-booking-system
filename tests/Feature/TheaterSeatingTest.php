<?php

namespace Tests\Feature;

use App\Models\Seat;
use App\Models\SeatingLayout;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TheaterSeatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_seat_count_must_match_auditorium_capacity(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $layout = SeatingLayout::query()->firstOrFail();
        $data = $layout->layout_data;
        $data['rows'][3]['seats'] = array_slice($data['rows'][3]['seats'], 0, 9);

        $this->postJson('/api/v1/admin/seating-layouts', [
            'aud_id' => $layout->aud_id,
            'layout_name' => 'Incorrect capacity',
            'layout_data' => $data,
            'version' => 2,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('layout_data');
    }

    public function test_new_show_creates_availability_for_every_configured_seat(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $existingShow = Show::query()->firstOrFail();

        $showId = $this->postJson('/api/v1/admin/shows', [
            'movie_id' => $existingShow->movie_id,
            'aud_id' => $existingShow->aud_id,
            'show_type' => '2D',
            'show_date' => now()->addDays(3)->toDateString(),
            'start_time' => '17:00:00',
            'language' => 'English',
        ])->assertCreated()
            ->json('data.show_id');

        $this->assertSame(40, ShowSeat::query()->where('show_id', $showId)->count());
        $this->assertSame(
            40,
            ShowSeat::query()->where('show_id', $showId)->where('status', 'available')->count()
        );
    }

    public function test_customers_can_hold_seats_and_other_customers_cannot_hold_them(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        $customer = User::factory()->create(['role' => 'customer']);
        $otherCustomer = User::factory()->create(['role' => 'customer']);

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/shows/{$show->getKey()}/seat-holds", [
            'seat_ids' => [$seatId],
        ])->assertCreated()
            ->assertJsonPath('data.0.status', 'held')
            ->assertJsonMissingPath('data.0.held_by');

        Sanctum::actingAs($otherCustomer);
        $this->postJson("/api/v1/shows/{$show->getKey()}/seat-holds", [
            'seat_ids' => [$seatId],
        ])->assertStatus(409);
        $this->deleteJson("/api/v1/shows/{$show->getKey()}/seat-holds")
            ->assertOk()
            ->assertJsonPath('data.released_count', 0);

        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'held',
            'held_by' => $customer->getKey(),
        ]);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/shows/{$show->getKey()}/seats")
            ->assertOk()
            ->assertJsonFragment(['seat_id' => $seatId, 'status' => 'held']);
        $this->deleteJson("/api/v1/shows/{$show->getKey()}/seat-holds")
            ->assertOk()
            ->assertJsonPath('data.released_count', 1);
    }

    public function test_expired_holds_are_released_by_the_scheduled_command(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $seatId = Seat::query()->where('aud_id', $show->aud_id)->value('seat_id');
        Sanctum::actingAs(User::factory()->create(['role' => 'customer']));

        $this->postJson("/api/v1/shows/{$show->getKey()}/seat-holds", [
            'seat_ids' => [$seatId],
        ])->assertCreated();

        $this->travel(11)->minutes();
        $this->artisan('cinema:release-expired-seat-holds')
            ->expectsOutput('Expired 0 pending booking(s) and released 1 expired seat hold(s).')
            ->assertExitCode(0);

        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $seatId,
            'status' => 'available',
            'hold_expires_at' => null,
            'held_by' => null,
        ]);

        $this->travelBack();
    }

    public function test_layout_and_seat_changes_are_blocked_during_an_active_show(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $layout = SeatingLayout::query()->firstOrFail();
        $seat = Seat::query()->where('aud_id', $layout->aud_id)->firstOrFail();

        $this->patchJson("/api/v1/admin/seating-layouts/{$layout->getKey()}", [
            'layout_name' => 'Changed during show',
        ])->assertStatus(409);

        $this->patchJson("/api/v1/admin/seats/{$seat->getKey()}", [
            'seat_type' => 'vip',
        ])->assertStatus(409);
    }

    public function test_replacing_a_historical_seat_preserves_old_show_inventory(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $show = Show::query()->firstOrFail();
        $layout = SeatingLayout::query()->where('aud_id', $show->aud_id)->firstOrFail();
        $oldSeat = Seat::query()
            ->where('aud_id', $show->aud_id)
            ->where('row_label', 'D')
            ->where('seat_number', 10)
            ->firstOrFail();

        $this->patchJson("/api/v1/admin/shows/{$show->getKey()}", [
            'status' => 'completed',
        ])->assertOk();

        $this->deleteJson("/api/v1/admin/seats/{$oldSeat->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $newSeatId = $this->postJson('/api/v1/admin/seats', [
            'aud_id' => $show->aud_id,
            'row_label' => 'E',
            'seat_number' => 1,
            'seat_type' => 'standard',
            'status' => 'active',
        ])->assertCreated()
            ->json('data.seat_id');

        $newLayoutData = $layout->layout_data;
        $newLayoutData['rows'][3]['seats'] = array_values(array_diff($newLayoutData['rows'][3]['seats'], [10]));
        $newLayoutData['rows'][] = ['label' => 'E', 'seats' => [1]];

        $this->postJson('/api/v1/admin/seating-layouts', [
            'aud_id' => $show->aud_id,
            'layout_name' => 'Updated layout',
            'layout_data' => $newLayoutData,
            'version' => 2,
            'status' => 'active',
        ])->assertCreated();

        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $oldSeat->getKey(),
        ]);
        $this->assertDatabaseHas('seating_layouts', [
            'layout_id' => $layout->getKey(),
            'status' => 'inactive',
        ]);

        $newShowId = $this->postJson('/api/v1/admin/shows', [
            'movie_id' => $show->movie_id,
            'aud_id' => $show->aud_id,
            'show_type' => '2D',
            'show_date' => now()->addDays(3)->toDateString(),
            'start_time' => '17:00:00',
            'language' => 'English',
        ])->assertCreated()
            ->json('data.show_id');

        $this->assertDatabaseHas('show_seats', [
            'show_id' => $newShowId,
            'seat_id' => $newSeatId,
            'status' => 'available',
        ]);
        $this->assertDatabaseMissing('show_seats', [
            'show_id' => $newShowId,
            'seat_id' => $oldSeat->getKey(),
        ]);
    }
}
