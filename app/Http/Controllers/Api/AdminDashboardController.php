<?php

namespace App\Http\Controllers\Api;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Cancellation;
use App\Models\FraudFlag;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Show;
use App\Models\User;
use App\Services\ReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminDashboardController
{
    public function show(ReportService $reports): JsonResponse
    {
        $seatTotals = DB::table('show_seats')
            ->join('shows', 'shows.show_id', '=', 'show_seats.show_id')
            ->join('seats', 'seats.seat_id', '=', 'show_seats.seat_id')
            ->where('shows.status', 'scheduled')
            ->whereDate('shows.show_date', '>=', today())
            ->whereIn('seats.status', ['active', 'available'])
            ->selectRaw("SUM(CASE WHEN show_seats.status = 'booked' THEN 1 ELSE 0 END) AS sold")
            ->selectRaw("SUM(CASE WHEN show_seats.status <> 'blocked' THEN 1 ELSE 0 END) AS sellable")
            ->first();

        $occupancyRate = (int) ($seatTotals->sellable ?? 0) > 0
            ? round(((int) $seatTotals->sold / (int) $seatTotals->sellable) * 100, 1)
            : 0;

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

        $topMovies = $reports->query('movie-ranking', [])->limit(10)->get()->map(fn ($row): array => [
            'movie_title' => $row->movie_title,
            'tickets_sold' => (int) $row->tickets_sold,
        ]);

        return ApiResponse::success([
            'summary' => [
                'total_bookings' => Booking::query()->count(),
                'tickets_sold' => BookingItem::query()->where('status', 'confirmed')->count(),
                'revenue' => (float) Payment::query()->where('status', 'paid')->sum('amount'),
                'active_users' => User::query()->where('status', User::STATUS_ACTIVE)->count(),
                'upcoming_shows' => Show::query()
                    ->where('status', 'scheduled')
                    ->whereDate('show_date', '>=', today())
                    ->count(),
                'cancellations' => Cancellation::query()->count(),
                'refunds' => (float) Refund::query()->where('status', 'processed')->sum('amount'),
                'occupancy_rate' => $occupancyRate,
                'pending_payments' => Payment::query()->where('status', 'pending')->count(),
                'open_fraud_signals' => FraudFlag::query()->where('status', 'open')->count(),
            ],
            'charts' => [
                'daily_ticket_sales' => $dailySales,
                'revenue_by_theater' => $theaterRevenue,
                'occupancy_by_show' => $occupancyByShow,
                'top_movies' => $topMovies,
            ],
        ], 'Administrator dashboard retrieved.');
    }
}
