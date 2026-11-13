<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Movie;
use App\Models\Theater;
use Database\Seeders\CinemaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CinemaBookingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_use_the_cinema_user_id_primary_key(): void
    {
        $user = User::factory()->create();

        $this->assertSame('user_id', $user->getKeyName());
        $this->assertDatabaseHas('users', [
            'user_id' => $user->getKey(),
            'email' => $user->email,
            'role' => 'customer',
            'status' => 'active',
        ]);
    }

    public function test_models_follow_the_booking_relationships(): void
    {
        $user = User::factory()->create();
        $theater = Theater::create([
            'name' => 'City Cinema',
            'address' => '1 Main Street',
            'city' => 'Kigali',
            'status' => 'active',
        ]);
        $auditorium = $theater->auditoriums()->create([
            'name' => 'Hall 1',
            'capacity' => 100,
            'status' => 'active',
        ]);
        $movie = Movie::create([
            'title' => 'Sample Movie',
            'language' => 'English',
            'duration' => 120,
            'status' => 'active',
        ]);
        $show = $movie->shows()->create([
            'aud_id' => $auditorium->getKey(),
            'show_type' => '2D',
            'show_date' => '2026-12-01',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'language' => 'English',
            'status' => 'scheduled',
        ]);
        $seat = $auditorium->seats()->create([
            'row_label' => 'A',
            'seat_number' => 1,
            'seat_type' => 'standard',
            'status' => 'available',
        ]);
        $showSeat = $show->showSeats()->create([
            'seat_id' => $seat->getKey(),
            'status' => 'available',
        ]);
        $ticketType = $show->ticketTypes()->create([
            'name' => 'Standard',
            'price' => 10,
            'quantity_total' => 100,
            'quantity_remaining' => 100,
        ]);
        $booking = $user->bookings()->create([
            'booking_reference' => 'BOOKING-TEST-001',
            'show_id' => $show->getKey(),
            'total_amount' => 10,
            'status' => 'pending',
        ]);
        $bookingItem = $booking->items()->create([
            'ticket_type_id' => $ticketType->getKey(),
            'show_seat_id' => $showSeat->getKey(),
            'price' => 10,
            'status' => 'pending',
        ]);
        $ticket = $bookingItem->ticket()->create([
            'ticket_code' => 'TICKET-TEST-001',
            'qr_token' => 'QR-TEST-001',
            'status' => 'valid',
        ]);

        $this->assertTrue($show->auditorium->theater->is($theater));
        $this->assertTrue($booking->show->movie->is($movie));
        $this->assertTrue($showSeat->seat->is($seat));
        $this->assertTrue($ticket->bookingItem->booking->user->is($user));
    }

    public function test_demo_seeder_creates_repeatable_sample_data(): void
    {
        $this->seed(CinemaDemoSeeder::class);
        $this->seed(CinemaDemoSeeder::class);

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('theaters', 1);
        $this->assertDatabaseCount('auditoriums', 2);
        $this->assertDatabaseCount('seating_layouts', 2);
        $this->assertDatabaseCount('seats', 80);
        $this->assertDatabaseCount('shows', 2);
        $this->assertDatabaseCount('ticket_types', 4);
        $this->assertDatabaseCount('show_seats', 80);
    }
}
