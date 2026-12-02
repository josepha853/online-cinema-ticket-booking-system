<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Movie;
use App\Models\Refund;
use App\Models\User;
use Database\Seeders\CinemaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManagerDashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_dashboard_reports_processed_refunds_and_movie_ticket_counts(): void
    {
        $this->seed(CinemaDemoSeeder::class);

        $manager = User::factory()->create(['role' => 'cinema_manager']);
        $customer = User::factory()->create(['role' => 'customer']);
        $movie = Movie::query()->where('title', 'Sample Cinema Feature')->firstOrFail();
        $show = $movie->shows()->firstOrFail();
        $ticketType = $show->ticketTypes()->firstOrFail();
        $booking = Booking::query()->create([
            'user_id' => $customer->getKey(),
            'booking_reference' => (string) Str::uuid(),
            'show_id' => $show->getKey(),
            'total_amount' => 5000,
            'status' => 'confirmed',
            'created_at' => now(),
        ]);
        BookingItem::query()->create([
            'booking_id' => $booking->getKey(),
            'ticket_type_id' => $ticketType->getKey(),
            'price' => 5000,
            'status' => 'confirmed',
        ]);
        Refund::query()->create([
            'booking_id' => $booking->getKey(),
            'amount' => 1250,
            'reason' => 'Test refund',
            'status' => 'processed',
            'processed_at' => now(),
        ]);

        Sanctum::actingAs($manager);

        $this->getJson('/api/v1/manager/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_refunds', 1250)
            ->assertJsonPath('data.top_movies.0.title', 'Sample Cinema Feature')
            ->assertJsonPath('data.top_movies.0.tickets_sold', 1)
            ->assertJsonPath('data.charts.top_movies.0.movie_title', 'Sample Cinema Feature')
            ->assertJsonPath('data.charts.top_movies.0.tickets_sold', 1)
            ->assertJsonStructure([
                'data' => [
                    'charts' => [
                        'daily_ticket_sales',
                        'revenue_by_theater',
                        'occupancy_by_show',
                    ],
                ],
            ]);
    }
}
