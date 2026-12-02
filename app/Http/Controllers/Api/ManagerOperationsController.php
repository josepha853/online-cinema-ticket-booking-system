<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditorium;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Cancellation;
use App\Models\Movie;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\Theater;
use App\Models\TicketCheckin;
use App\Services\ReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagerOperationsController extends Controller
{
    public function dashboard(ReportService $reports): JsonResponse
    {
        // 1. Total Tickets Sold
        $totalTicketsSold = BookingItem::query()
            ->where('status', 'confirmed')
            ->count();

        // 2. Total Gross Revenue (from paid payments)
        $totalRevenue = (float) Payment::query()
            ->where('status', 'paid')
            ->sum('amount');

        // 3. Upcoming Scheduled Shows
        $upcomingShowsCount = Show::query()
            ->where('status', 'scheduled')
            ->whereDate('show_date', '>=', today())
            ->count();

        // 4. Overall Seat Occupancy Rate
        $totalAuditoriumCapacity = (int) Auditorium::query()->where('status', 'active')->sum('capacity');
        $bookedSeatsToday = ShowSeat::query()
            ->where('status', 'booked')
            ->whereHas('show', fn ($q) => $q->whereDate('show_date', today()))
            ->count();

        $occupancyRate = $totalAuditoriumCapacity > 0
            ? round(($bookedSeatsToday / max($totalAuditoriumCapacity, 1)) * 100, 1)
            : 0;

        // 5. Total Refunds Issued
        $totalRefunds = (float) Refund::query()->where('status', 'processed')->sum('amount');

        // 6. Top Performing Movies (by revenue and ticket count)
        $topMovies = Movie::query()
            ->where('status', 'active')
            ->withCount(['shows as tickets_sold' => function ($query) {
                $query->join('bookings', 'bookings.show_id', '=', 'shows.show_id')
                    ->join('booking_items', 'booking_items.booking_id', '=', 'bookings.booking_id')
                    ->where('booking_items.status', 'confirmed');
            }])
            ->limit(5)
            ->get();

        $dailySales = $reports->query('daily-ticket-sales', [
            'from' => today()->subDays(6)->toDateString(),
            'to' => today()->toDateString(),
        ])->get()
            ->groupBy('sales_date')
            ->map(fn ($rows, $date): array => [
                'date' => $date,
                'tickets_sold' => (int) $rows->sum('tickets_sold'),
            ])
            ->values();

        $theaterRevenue = $reports->query('revenue-analysis', [
            'from' => today()->subDays(29)->toDateString(),
            'to' => today()->toDateString(),
        ])->get()
            ->groupBy('theater_id')
            ->map(fn ($rows): array => [
                'theater_name' => $rows->first()->theater_name,
                'revenue' => (float) $rows->sum(
                    fn ($row): float => (float) $row->successful_payments + (float) $row->cash_collected
                ),
            ])
            ->values();

        $occupancyByShow = $reports->query('show-occupancy', [
            'from' => today()->toDateString(),
            'to' => today()->addDays(30)->toDateString(),
        ])->limit(10)->get()->map(fn ($row): array => [
            'show' => $row->movie_title.' · '.$row->show_date,
            'occupancy_rate' => (float) $row->occupancy_rate,
        ]);

        // 7. Recent Upcoming Shows
        $upcomingShows = Show::query()
            ->where('status', 'scheduled')
            ->whereDate('show_date', '>=', today())
            ->with(['movie', 'auditorium.theater'])
            ->orderBy('show_date')
            ->orderBy('start_time')
            ->limit(6)
            ->get();

        return ApiResponse::success([
            'total_tickets_sold' => $totalTicketsSold,
            'total_revenue' => $totalRevenue,
            'upcoming_shows_count' => $upcomingShowsCount,
            'occupancy_rate' => $occupancyRate,
            'total_refunds' => $totalRefunds,
            'top_movies' => $topMovies,
            'charts' => [
                'daily_ticket_sales' => $dailySales,
                'revenue_by_theater' => $theaterRevenue,
                'occupancy_by_show' => $occupancyByShow,
                'top_movies' => $topMovies->map(fn (Movie $movie): array => [
                    'movie_title' => $movie->title,
                    'tickets_sold' => (int) $movie->tickets_sold,
                ])->values(),
            ],
            'upcoming_shows' => $upcomingShows,
        ], 'Cinema Manager dashboard retrieved.');
    }

    public function ticketSales(Request $request): JsonResponse
    {
        $query = DB::table('booking_items')
            ->join('bookings', 'booking_items.booking_id', '=', 'bookings.booking_id')
            ->join('shows', 'bookings.show_id', '=', 'shows.show_id')
            ->join('movies', 'shows.movie_id', '=', 'movies.movie_id')
            ->join('auditoriums', 'shows.aud_id', '=', 'auditoriums.aud_id')
            ->where('booking_items.status', 'confirmed')
            ->selectRaw('
                movies.title as movie_title,
                shows.show_date,
                shows.start_time,
                auditoriums.name as auditorium_name,
                COUNT(booking_items.booking_item_id) as tickets_sold,
                SUM(booking_items.price) as total_sales
            ')
            ->groupBy('shows.show_id', 'movies.title', 'shows.show_date', 'shows.start_time', 'auditoriums.name')
            ->orderByDesc('shows.show_date')
            ->orderByDesc('tickets_sold');

        return ApiResponse::paginated($query->paginate(20), 'Ticket sales breakdown retrieved.');
    }

    public function revenue(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->where('status', 'paid')
            ->with(['booking.user', 'booking.show.movie'])
            ->orderByDesc('paid_at')
            ->paginate(20);

        return ApiResponse::paginated($payments, 'Revenue transactions retrieved.');
    }

    public function occupancy(Request $request): JsonResponse
    {
        $shows = Show::query()
            ->where('status', 'scheduled')
            ->whereDate('show_date', '>=', today()->subDays(7))
            ->with(['movie', 'auditorium'])
            ->withCount([
                'showSeats as total_seats',
                'showSeats as booked_seats' => fn ($q) => $q->where('status', 'booked'),
                'showSeats as available_seats' => fn ($q) => $q->where('status', 'available'),
            ])
            ->orderByDesc('show_date')
            ->orderByDesc('start_time')
            ->paginate(20);

        return ApiResponse::paginated($shows, 'Auditorium occupancy retrieved.');
    }

    public function staffActivity(Request $request): JsonResponse
    {
        $checkins = TicketCheckin::query()
            ->with(['staff', 'ticket.bookingItem.booking.show.movie'])
            ->orderByDesc('checked_in_at')
            ->paginate(25);

        return ApiResponse::paginated($checkins, 'Staff check-in activity logs retrieved.');
    }
}

