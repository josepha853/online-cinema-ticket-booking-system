<?php

namespace Tests\Feature;

use App\Models\Seat;
use App\Models\Auditorium;
use App\Models\SeatingLayout;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\Theater;
use App\Models\User;
use App\Services\ShowSeatInventory;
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

    public function test_creating_layout_generates_individual_seats_when_auditorium_has_none(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $auditorium = $this->createEmptyAuditorium();

        $this->postJson('/api/v1/admin/seating-layouts', [
            'aud_id' => $auditorium->getKey(),
            'layout_name' => 'Generated seats',
            'layout_data' => $this->fourSeatLayout(),
            'version' => 1,
        ])->assertCreated();

        $this->assertSame(4, $auditorium->seats()->count());
        $this->assertDatabaseHas('seats', [
            'aud_id' => $auditorium->getKey(),
            'row_label' => 'A',
            'seat_number' => 1,
            'seat_type' => 'standard',
            'status' => 'available',
        ]);
        $this->assertDatabaseHas('seats', [
            'aud_id' => $auditorium->getKey(),
            'row_label' => 'B',
            'seat_number' => 2,
            'seat_type' => 'standard',
            'status' => 'available',
        ]);
    }

    public function test_layout_version_is_assigned_automatically_when_omitted(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $auditorium = $this->createEmptyAuditorium();
        $auditorium->seatingLayouts()->create([
            'layout_name' => 'First layout',
            'layout_data' => $this->fourSeatLayout(),
            'version' => 1,
            'status' => 'inactive',
        ]);

        $this->postJson('/api/v1/admin/seating-layouts', [
            'aud_id' => $auditorium->getKey(),
            'layout_name' => 'Second layout',
            'layout_data' => $this->fourSeatLayout(),
        ])->assertCreated()
            ->assertJsonPath('data.version', 2);
    }

    public function test_auditorium_details_report_active_show_layout_restrictions(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $auditorium = Auditorium::query()
            ->whereHas('shows', fn ($query) => $query->where('status', 'scheduled'))
            ->firstOrFail();

        $this->getJson("/api/v1/admin/auditoriums/{$auditorium->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.has_active_shows', true);
    }

    public function test_creating_layout_fills_missing_seats_and_rejects_conflicting_existing_seats_atomically(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $auditorium = $this->createEmptyAuditorium();
        $auditorium->seats()->create([
            'row_label' => 'A',
            'seat_number' => 1,
            'seat_type' => 'standard',
            'status' => 'available',
        ]);

        $this->postJson('/api/v1/admin/seating-layouts', [
            'aud_id' => $auditorium->getKey(),
            'layout_name' => 'Completed seats',
            'layout_data' => $this->fourSeatLayout(),
            'version' => 1,
        ])->assertCreated();

        $this->assertSame(4, $auditorium->seats()->count());

        $conflictingAuditorium = $this->createEmptyAuditorium();
        $conflictingAuditorium->seats()->create([
            'row_label' => 'X',
            'seat_number' => 1,
            'seat_type' => 'standard',
            'status' => 'available',
        ]);

        $this->postJson('/api/v1/admin/seating-layouts', [
            'aud_id' => $conflictingAuditorium->getKey(),
            'layout_name' => 'Conflicting seats',
            'layout_data' => $this->fourSeatLayout(),
            'version' => 1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('layout_data');

        $this->assertSame(1, $conflictingAuditorium->seats()->count());
        $this->assertDatabaseMissing('seating_layouts', [
            'aud_id' => $conflictingAuditorium->getKey(),
            'layout_name' => 'Conflicting seats',
        ]);
    }

    public function test_updating_layout_generates_any_missing_individual_seats(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $auditorium = $this->createEmptyAuditorium();
        $layout = $auditorium->seatingLayouts()->create([
            'layout_name' => 'Existing layout',
            'layout_data' => $this->fourSeatLayout(),
            'version' => 1,
            'status' => 'active',
        ]);

        $this->patchJson("/api/v1/admin/seating-layouts/{$layout->getKey()}", [
            'layout_name' => 'Updated layout',
        ])->assertOk();

        $this->assertSame(4, $auditorium->seats()->count());
        $this->assertDatabaseHas('seating_layouts', [
            'layout_id' => $layout->getKey(),
            'layout_name' => 'Updated layout',
        ]);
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

    public function test_adding_a_seat_during_an_active_show_expands_and_syncs_inventory(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $auditorium = Auditorium::query()->get()->first(
            fn (Auditorium $item): bool => $item->hasActiveShows()
        );
        $this->assertNotNull($auditorium);

        $show = $auditorium->activeShows()->firstOrFail();
        $oldLayout = $auditorium->activeLayout()->firstOrFail();
        app(ShowSeatInventory::class)->initialize($show);

        $bookedSeat = $auditorium->operationalSeats()->firstOrFail();
        $bookedShowSeat = ShowSeat::query()
            ->where('show_id', $show->getKey())
            ->where('seat_id', $bookedSeat->getKey())
            ->firstOrFail();
        $bookedShowSeat->update(['status' => 'booked']);

        $newSeatId = $this->postJson('/api/v1/admin/seats', [
            'aud_id' => $auditorium->getKey(),
            'row_label' => 'A',
            'seat_number' => 20,
            'seat_type' => 'standard',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('message', 'Seat created; auditorium capacity and seating layout expanded, and active show inventories synchronized.')
            ->json('data.seat_id');

        $this->assertDatabaseHas('auditoriums', [
            'aud_id' => $auditorium->getKey(),
            'capacity' => $auditorium->capacity + 1,
        ]);
        $this->assertDatabaseHas('seating_layouts', [
            'layout_id' => $oldLayout->getKey(),
            'status' => 'inactive',
        ]);
        $newLayout = $auditorium->activeLayout()->firstOrFail();
        $this->assertSame($oldLayout->version + 1, $newLayout->version);
        $this->assertContains(20, $newLayout->layout_data['rows'][0]['seats']);
        $this->assertDatabaseHas('show_seats', [
            'show_id' => $show->getKey(),
            'seat_id' => $newSeatId,
            'status' => 'available',
        ]);
        $this->assertSame('booked', $bookedShowSeat->fresh()->status);

        $newShowId = $this->postJson('/api/v1/admin/shows', [
            'movie_id' => $show->movie_id,
            'aud_id' => $auditorium->getKey(),
            'show_type' => '2D',
            'show_date' => now()->addYear()->toDateString(),
            'start_time' => '17:00:00',
            'language' => 'English',
        ])->assertCreated()
            ->json('data.show_id');

        $this->assertSame(41, ShowSeat::query()->where('show_id', $newShowId)->count());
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

    private function createEmptyAuditorium(int $capacity = 4): Auditorium
    {
        return Theater::query()->firstOrFail()->auditoriums()->create([
            'name' => 'Test auditorium '.$capacity.'-'.uniqid(),
            'capacity' => $capacity,
            'status' => 'active',
        ]);
    }

    /**
     * @return array{rows: array<int, array{label: string, seats: array<int, int>}>}
     */
    private function fourSeatLayout(): array
    {
        return [
            'rows' => [
                ['label' => 'A', 'seats' => [1, 2]],
                ['label' => 'B', 'seats' => [1, 2]],
            ],
        ];
    }
}
