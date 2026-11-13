<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReportService
{
    private const REPORTS = [
        'daily-ticket-sales',
        'revenue-analysis',
        'theater-performance',
        'show-occupancy',
        'movie-ranking',
        'ticket-category-analysis',
        'cancellation-analysis',
        'refund-summary',
        'loyalty-program',
        'feedback-ratings',
        'staff-check-in-activity',
        'fraud-monitoring',
        'audit-trail',
    ];

    /**
     * @return list<string>
     */
    public function reports(): array
    {
        return self::REPORTS;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function query(string $report, array $filters): Builder
    {
        return match ($report) {
            'daily-ticket-sales' => $this->dailyTicketSales($filters),
            'revenue-analysis' => $this->revenueAnalysis($filters),
            'theater-performance' => $this->theaterPerformance($filters),
            'show-occupancy' => $this->showOccupancy($filters),
            'movie-ranking' => $this->movieRanking($filters),
            'ticket-category-analysis' => $this->ticketCategoryAnalysis($filters),
            'cancellation-analysis' => $this->cancellationAnalysis($filters),
            'refund-summary' => $this->refundSummary($filters),
            'loyalty-program' => $this->loyaltyProgram($filters),
            'feedback-ratings' => $this->feedbackRatings($filters),
            'staff-check-in-activity' => $this->staffCheckinActivity($filters),
            'fraud-monitoring' => $this->fraudMonitoring($filters),
            'audit-trail' => $this->auditTrail($filters),
            default => throw new InvalidArgumentException('Unknown report type.'),
        };
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function dailyTicketSales(array $filters): Builder
    {
        $query = $this->ticketSalesBase()
            ->where('booking_items.status', 'confirmed');
        $this->applyShowFilters($query, $filters, true, true, 'bookings.created_at');

        return $query
            ->selectRaw('DATE(bookings.created_at) AS sales_date')
            ->addSelect('ticket_types.type_id AS ticket_type_id', 'ticket_types.name AS ticket_category')
            ->selectRaw('COUNT(booking_items.booking_item_id) AS tickets_sold')
            ->selectRaw('COUNT(DISTINCT bookings.booking_id) AS bookings_created')
            ->selectRaw('SUM(booking_items.price) AS ticket_value')
            ->groupByRaw('DATE(bookings.created_at), ticket_types.type_id, ticket_types.name')
            ->orderBy('sales_date')
            ->orderBy('ticket_category');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function revenueAnalysis(array $filters): Builder
    {
        $query = DB::table('payments')
            ->join('bookings', 'bookings.booking_id', '=', 'payments.booking_id')
            ->join('shows', 'shows.show_id', '=', 'bookings.show_id')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id');
        $this->applyShowFilters($query, $filters, true, false, 'COALESCE(payments.paid_at, bookings.created_at)');
        if (isset($filters['payment_status'])) {
            $query->where('payments.status', $filters['payment_status']);
        }

        return $query
            ->selectRaw('DATE(COALESCE(payments.paid_at, bookings.created_at)) AS period')
            ->addSelect(
                'theaters.theater_id',
                'theaters.name AS theater_name',
                'shows.show_id',
                'payments.status AS payment_status',
                'payments.method AS payment_method',
            )
            ->selectRaw('COUNT(DISTINCT payments.payment_id) AS payment_count')
            ->selectRaw('SUM(payments.amount) AS amount')
            ->selectRaw("SUM(CASE WHEN payments.status = 'paid' AND payments.method <> 'cash' THEN payments.amount ELSE 0 END) AS successful_payments")
            ->selectRaw("SUM(CASE WHEN payments.status = 'pending' THEN payments.amount ELSE 0 END) AS pending_payments")
            ->selectRaw("SUM(CASE WHEN payments.status = 'failed' THEN payments.amount ELSE 0 END) AS failed_payments")
            ->selectRaw("SUM(CASE WHEN payments.status = 'paid' AND payments.method = 'cash' THEN payments.amount ELSE 0 END) AS cash_collected")
            ->selectRaw("SUM(CASE WHEN payments.status = 'pending' AND payments.method = 'cash' THEN payments.amount ELSE 0 END) AS cash_uncollected")
            ->groupByRaw('DATE(COALESCE(payments.paid_at, bookings.created_at)), theaters.theater_id, theaters.name, shows.show_id, payments.status, payments.method')
            ->orderBy('period')
            ->orderBy('theater_name');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function theaterPerformance(array $filters): Builder
    {
        $ticketSales = DB::table('booking_items')
            ->select('booking_id')
            ->selectRaw('COUNT(*) AS tickets_sold')
            ->selectRaw('SUM(price) AS ticket_value')
            ->where('status', 'confirmed')
            ->groupBy('booking_id');
        $paidPayments = DB::table('payments')
            ->select('booking_id')
            ->selectRaw('SUM(amount) AS paid_revenue')
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->groupBy('booking_id');
        $occupancy = $this->theaterOccupancy($filters);

        $query = DB::table('bookings')
            ->join('shows', 'shows.show_id', '=', 'bookings.show_id')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id')
            ->leftJoinSub($ticketSales, 'ticket_sales', 'ticket_sales.booking_id', '=', 'bookings.booking_id')
            ->leftJoinSub($paidPayments, 'paid_payments', 'paid_payments.booking_id', '=', 'bookings.booking_id')
            ->leftJoinSub($occupancy, 'theater_occupancy', 'theater_occupancy.theater_id', '=', 'theaters.theater_id');
        $this->applyShowFilters($query, $filters, true, false, 'bookings.created_at');

        return $query
            ->select('theaters.theater_id', 'theaters.name AS theater_name', 'theaters.city')
            ->selectRaw('COUNT(DISTINCT bookings.booking_id) AS bookings_created')
            ->selectRaw('COALESCE(SUM(ticket_sales.tickets_sold), 0) AS tickets_sold')
            ->selectRaw('COALESCE(SUM(ticket_sales.ticket_value), 0) AS ticket_value')
            ->selectRaw('COALESCE(SUM(paid_payments.paid_revenue), 0) AS paid_revenue')
            ->selectRaw('COALESCE(MAX(theater_occupancy.sold), 0) AS seats_sold')
            ->selectRaw('COALESCE(MAX(theater_occupancy.sellable), 0) AS sellable_seats')
            ->selectRaw('CASE WHEN COALESCE(MAX(theater_occupancy.sellable), 0) = 0 THEN 0 ELSE ROUND(MAX(theater_occupancy.sold) * 100.0 / MAX(theater_occupancy.sellable), 2) END AS occupancy_rate')
            ->groupBy('theaters.theater_id', 'theaters.name', 'theaters.city')
            ->orderByDesc('paid_revenue');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function showOccupancy(array $filters): Builder
    {
        $query = $this->showSeatBase();
        $this->applyShowFilters($query, $filters, false, false);
        $this->applyRelatedBookingFilters($query, $filters);

        return $query
            ->select(
                'shows.show_id',
                'shows.show_date',
                'shows.start_time',
                'movies.title AS movie_title',
                'theaters.theater_id',
                'theaters.name AS theater_name',
                'theaters.city',
                'auditoriums.aud_id',
                'auditoriums.name AS auditorium_name',
            )
            ->selectRaw("SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status <> 'blocked' THEN 1 ELSE 0 END) AS sellable_seats")
            ->selectRaw("SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status = 'available' THEN 1 ELSE 0 END) AS seats_available")
            ->selectRaw("SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status IN ('held', 'reserved') THEN 1 ELSE 0 END) AS seats_held")
            ->selectRaw("SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status = 'booked' THEN 1 ELSE 0 END) AS seats_sold")
            ->selectRaw("CASE WHEN SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status <> 'blocked' THEN 1 ELSE 0 END) = 0 THEN 0 ELSE ROUND(SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status = 'booked' THEN 1 ELSE 0 END) * 100.0 / SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status <> 'blocked' THEN 1 ELSE 0 END), 2) END AS occupancy_rate")
            ->groupBy(
                'shows.show_id',
                'shows.show_date',
                'shows.start_time',
                'movies.title',
                'theaters.theater_id',
                'theaters.name',
                'theaters.city',
                'auditoriums.aud_id',
                'auditoriums.name',
            )
            ->orderBy('shows.show_date')
            ->orderBy('shows.start_time');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function movieRanking(array $filters): Builder
    {
        $query = $this->ticketSalesBase()
            ->where('booking_items.status', 'confirmed');
        $this->applyShowFilters($query, $filters, true, true, 'bookings.created_at');
        $feedback = DB::table('feedback')
            ->join('shows AS feedback_shows', 'feedback_shows.show_id', '=', 'feedback.show_id')
            ->select('feedback_shows.movie_id')
            ->selectRaw('AVG(feedback.rating) AS average_rating')
            ->selectRaw('COUNT(feedback.feedback_id) AS rating_count')
            ->groupBy('feedback_shows.movie_id');

        return $query
            ->leftJoinSub($feedback, 'movie_feedback', 'movie_feedback.movie_id', '=', 'movies.movie_id')
            ->select('movies.movie_id', 'movies.title AS movie_title')
            ->selectRaw('COUNT(booking_items.booking_item_id) AS tickets_sold')
            ->selectRaw('COUNT(DISTINCT bookings.booking_id) AS bookings_created')
            ->selectRaw('SUM(booking_items.price) AS ticket_value')
            ->selectRaw('COALESCE(MAX(movie_feedback.average_rating), 0) AS average_rating')
            ->selectRaw('COALESCE(MAX(movie_feedback.rating_count), 0) AS rating_count')
            ->groupBy('movies.movie_id', 'movies.title')
            ->orderByDesc('tickets_sold');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function ticketCategoryAnalysis(array $filters): Builder
    {
        $query = $this->ticketSalesBase()
            ->where('booking_items.status', 'confirmed');
        $this->applyShowFilters($query, $filters, true, true, 'bookings.created_at');

        return $query
            ->select('ticket_types.type_id AS ticket_type_id', 'ticket_types.name AS ticket_category')
            ->selectRaw('COUNT(booking_items.booking_item_id) AS tickets_sold')
            ->selectRaw('COUNT(DISTINCT bookings.booking_id) AS bookings_created')
            ->selectRaw('SUM(booking_items.price) AS ticket_value')
            ->groupBy('ticket_types.type_id', 'ticket_types.name')
            ->orderByDesc('tickets_sold');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function cancellationAnalysis(array $filters): Builder
    {
        $query = DB::table('cancellations')
            ->join('bookings', 'bookings.booking_id', '=', 'cancellations.booking_id')
            ->join('shows', 'shows.show_id', '=', 'bookings.show_id')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id');
        $this->applyShowFilters($query, $filters, true, false, 'cancellations.created_at');

        return $query
            ->selectRaw('DATE(cancellations.created_at) AS cancellation_date')
            ->addSelect(
                'theaters.theater_id',
                'theaters.name AS theater_name',
                'shows.show_id',
                'cancellations.status',
                'cancellations.reason',
            )
            ->selectRaw('COUNT(cancellations.cancellation_id) AS cancellation_count')
            ->selectRaw('SUM(cancellations.fee_amount) AS cancellation_fees')
            ->selectRaw('SUM(cancellations.refund_amount) AS refund_amount')
            ->groupByRaw('DATE(cancellations.created_at), theaters.theater_id, theaters.name, shows.show_id, cancellations.status, cancellations.reason')
            ->orderBy('cancellation_date');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function refundSummary(array $filters): Builder
    {
        $query = DB::table('refunds')
            ->join('bookings', 'bookings.booking_id', '=', 'refunds.booking_id')
            ->join('shows', 'shows.show_id', '=', 'bookings.show_id')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id')
            ->leftJoin('payments', 'payments.payment_id', '=', 'refunds.payment_id');
        $this->applyShowFilters($query, $filters, true, false, 'refunds.processed_at');
        if (isset($filters['refund_status'])) {
            $query->where('refunds.status', $filters['refund_status']);
        }

        return $query
            ->select(
                'refunds.status',
                'theaters.theater_id',
                'theaters.name AS theater_name',
                'shows.show_id',
                'payments.method AS payment_method',
            )
            ->selectRaw('COUNT(DISTINCT refunds.refund_id) AS refund_count')
            ->selectRaw('SUM(refunds.amount) AS refund_amount')
            ->groupBy('refunds.status', 'theaters.theater_id', 'theaters.name', 'shows.show_id', 'payments.method')
            ->orderBy('refunds.status')
            ->orderBy('theater_name');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function loyaltyProgram(array $filters): Builder
    {
        $query = DB::table('loyalty_transactions')
            ->leftJoin('bookings', 'bookings.booking_id', '=', 'loyalty_transactions.booking_id')
            ->leftJoin('shows', 'shows.show_id', '=', 'bookings.show_id')
            ->leftJoin('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->leftJoin('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id');
        if (isset($filters['city'])) {
            $query->where('theaters.city', $filters['city']);
        }
        if (isset($filters['theater_id'])) {
            $query->where('theaters.theater_id', $filters['theater_id']);
        }
        if (isset($filters['auditorium_id'])) {
            $query->where('auditoriums.aud_id', $filters['auditorium_id']);
        }
        if (isset($filters['show_id'])) {
            $query->where('shows.show_id', $filters['show_id']);
        }
        if (isset($filters['booking_status'])) {
            $query->where('bookings.status', $filters['booking_status']);
        }
        $this->applyDateFilters($query, $filters, 'loyalty_transactions.created_at');

        return $query
            ->selectRaw('DATE(loyalty_transactions.created_at) AS transaction_date')
            ->addSelect('loyalty_transactions.transaction_type')
            ->selectRaw('COUNT(*) AS transaction_count')
            ->selectRaw('SUM(CASE WHEN loyalty_transactions.points > 0 THEN loyalty_transactions.points ELSE 0 END) AS points_earned')
            ->selectRaw('SUM(CASE WHEN loyalty_transactions.points < 0 THEN -loyalty_transactions.points ELSE 0 END) AS points_redeemed')
            ->selectRaw('SUM(loyalty_transactions.points) AS net_points')
            ->selectRaw('(SELECT COALESCE(SUM(points_balance), 0) FROM loyalty_accounts) AS outstanding_points')
            ->groupByRaw('DATE(loyalty_transactions.created_at), loyalty_transactions.transaction_type')
            ->orderBy('transaction_date');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function feedbackRatings(array $filters): Builder
    {
        $query = DB::table('feedback')
            ->join('shows', 'shows.show_id', '=', 'feedback.show_id')
            ->join('movies', 'movies.movie_id', '=', 'shows.movie_id')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id');
        $this->applyShowFilters($query, $filters, false, false, 'feedback.created_at');
        $this->applyRelatedBookingFilters($query, $filters);

        return $query
            ->select(
                'shows.show_id',
                'movies.title AS movie_title',
                'theaters.theater_id',
                'theaters.name AS theater_name',
                'feedback.status',
            )
            ->selectRaw('COUNT(feedback.feedback_id) AS feedback_count')
            ->selectRaw('AVG(feedback.rating) AS average_rating')
            ->selectRaw('MIN(feedback.rating) AS lowest_rating')
            ->selectRaw('MAX(feedback.rating) AS highest_rating')
            ->groupBy('shows.show_id', 'movies.title', 'theaters.theater_id', 'theaters.name', 'feedback.status')
            ->orderByDesc('average_rating');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function staffCheckinActivity(array $filters): Builder
    {
        $query = DB::table('audit_logs')
            ->join('users', 'users.user_id', '=', 'audit_logs.user_id')
            ->whereIn('audit_logs.action', ['ticket.checkin_accepted', 'ticket.checkin_rejected']);
        $this->applyDateFilters($query, $filters, 'audit_logs.created_at');
        if (isset($filters['actor_id'])) {
            $query->where('audit_logs.user_id', $filters['actor_id']);
        }
        if (isset($filters['show_id']) || isset($filters['theater_id']) || isset($filters['auditorium_id']) || isset($filters['city'])) {
            $query->whereIn('audit_logs.details->show_id', $this->filteredShowIds($filters));
        }

        return $query
            ->select('users.user_id AS staff_id', 'users.name AS staff_name')
            ->selectRaw('DATE(audit_logs.created_at) AS activity_date')
            ->addSelect('audit_logs.details->show_id AS show_id')
            ->selectRaw("SUM(CASE WHEN audit_logs.action = 'ticket.checkin_accepted' THEN 1 ELSE 0 END) AS accepted_scans")
            ->selectRaw("SUM(CASE WHEN audit_logs.action = 'ticket.checkin_rejected' THEN 1 ELSE 0 END) AS rejected_scans")
            ->groupBy('users.user_id', 'users.name', 'activity_date', 'audit_logs.details->show_id')
            ->orderByDesc('activity_date')
            ->orderBy('staff_name');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function fraudMonitoring(array $filters): Builder
    {
        $query = DB::table('fraud_flags')
            ->leftJoin('bookings', 'bookings.booking_id', '=', 'fraud_flags.booking_id')
            ->leftJoin('shows', 'shows.show_id', '=', 'bookings.show_id')
            ->leftJoin('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->leftJoin('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id');
        $this->applyDateFilters($query, $filters, 'fraud_flags.created_at');
        if (isset($filters['flag_status'])) {
            $query->where('fraud_flags.status', $filters['flag_status']);
        }
        if (isset($filters['city'])) {
            $query->where('theaters.city', $filters['city']);
        }
        if (isset($filters['theater_id'])) {
            $query->where('theaters.theater_id', $filters['theater_id']);
        }
        if (isset($filters['auditorium_id'])) {
            $query->where('auditoriums.aud_id', $filters['auditorium_id']);
        }
        if (isset($filters['show_id'])) {
            $query->where('shows.show_id', $filters['show_id']);
        }
        if (isset($filters['booking_status'])) {
            $query->where('bookings.status', $filters['booking_status']);
        }

        return $query
            ->select('fraud_flags.flag_type', 'fraud_flags.status')
            ->selectRaw('COUNT(DISTINCT fraud_flags.flag_id) AS flag_count')
            ->selectRaw('COUNT(DISTINCT fraud_flags.user_id) AS affected_users')
            ->selectRaw('MAX(fraud_flags.created_at) AS last_flagged_at')
            ->groupBy('fraud_flags.flag_type', 'fraud_flags.status')
            ->orderBy('fraud_flags.flag_type')
            ->orderBy('fraud_flags.status');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function auditTrail(array $filters): Builder
    {
        $query = DB::table('audit_logs')
            ->leftJoin('users', 'users.user_id', '=', 'audit_logs.user_id');
        $this->applyDateFilters($query, $filters, 'audit_logs.created_at');
        if (isset($filters['actor_id'])) {
            $query->where('audit_logs.user_id', $filters['actor_id']);
        }
        if (isset($filters['action'])) {
            $query->where('audit_logs.action', $filters['action']);
        }
        if (isset($filters['show_id'])) {
            $query->where(function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where('audit_logs.target_table', 'shows')
                        ->where('audit_logs.target_id', (string) $filters['show_id']);
                })->orWhere('audit_logs.details->show_id', (string) $filters['show_id']);
            });
        }

        return $query
            ->select(
                'audit_logs.log_id',
                'audit_logs.action',
                'audit_logs.target_table',
                'audit_logs.target_id',
                'audit_logs.details',
                'audit_logs.created_at',
                'users.user_id AS actor_id',
                'users.name AS actor_name',
            )
            ->orderByDesc('audit_logs.created_at')
            ->orderByDesc('audit_logs.log_id');
    }

    private function ticketSalesBase(): Builder
    {
        return DB::table('booking_items')
            ->join('bookings', 'bookings.booking_id', '=', 'booking_items.booking_id')
            ->join('ticket_types', 'ticket_types.type_id', '=', 'booking_items.ticket_type_id')
            ->join('show_seats', 'show_seats.show_seat_id', '=', 'booking_items.show_seat_id')
            ->join('shows', 'shows.show_id', '=', 'bookings.show_id')
            ->join('movies', 'movies.movie_id', '=', 'shows.movie_id')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id');
    }

    private function showSeatBase(): Builder
    {
        return DB::table('show_seats')
            ->join('seats', 'seats.seat_id', '=', 'show_seats.seat_id')
            ->join('shows', 'shows.show_id', '=', 'show_seats.show_id')
            ->join('movies', 'movies.movie_id', '=', 'shows.movie_id')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function theaterOccupancy(array $filters): Builder
    {
        $query = $this->showSeatBase();
        $this->applyShowFilters($query, $filters, false, false);

        return $query
            ->select('theaters.theater_id')
            ->selectRaw("SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status = 'booked' THEN 1 ELSE 0 END) AS sold")
            ->selectRaw("SUM(CASE WHEN seats.status IN ('active', 'available') AND show_seats.status <> 'blocked' THEN 1 ELSE 0 END) AS sellable")
            ->groupBy('theaters.theater_id');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyShowFilters(
        Builder $query,
        array $filters,
        bool $hasBookings,
        bool $hasItems,
        string $dateColumn = 'shows.show_date',
    ): void {
        if (isset($filters['city'])) {
            $query->where('theaters.city', $filters['city']);
        }
        if (isset($filters['theater_id'])) {
            $query->where('theaters.theater_id', $filters['theater_id']);
        }
        if (isset($filters['auditorium_id'])) {
            $query->where('auditoriums.aud_id', $filters['auditorium_id']);
        }
        if (isset($filters['show_id'])) {
            $query->where('shows.show_id', $filters['show_id']);
        }
        if (isset($filters['ticket_type_id'])) {
            if ($hasItems) {
                $query->where('booking_items.ticket_type_id', $filters['ticket_type_id']);
            } else {
                $query->whereExists(function (Builder $subquery) use ($filters): void {
                    $subquery->selectRaw('1')
                        ->from('ticket_types')
                        ->whereColumn('ticket_types.show_id', 'shows.show_id')
                        ->where('ticket_types.type_id', $filters['ticket_type_id']);
                });
            }
        }
        if ($hasBookings && isset($filters['booking_status'])) {
            $query->where('bookings.status', $filters['booking_status']);
        }
        $this->applyDateFilters($query, $filters, $dateColumn);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyRelatedBookingFilters(Builder $query, array $filters): void
    {
        if (! isset($filters['booking_status'])) {
            return;
        }

        $query->whereExists(function (Builder $subquery) use ($filters): void {
            $subquery->selectRaw('1')
                ->from('bookings')
                ->whereColumn('bookings.show_id', 'shows.show_id')
                ->where('bookings.status', $filters['booking_status']);
            if (isset($filters['ticket_type_id'])) {
                $subquery->join('booking_items', 'booking_items.booking_id', '=', 'bookings.booking_id')
                    ->where('booking_items.ticket_type_id', $filters['ticket_type_id']);
            }
        });
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function filteredShowIds(array $filters): Builder
    {
        $query = DB::table('shows')
            ->join('auditoriums', 'auditoriums.aud_id', '=', 'shows.aud_id')
            ->join('theaters', 'theaters.theater_id', '=', 'auditoriums.theater_id')
            ->select('shows.show_id');
        if (isset($filters['city'])) {
            $query->where('theaters.city', $filters['city']);
        }
        if (isset($filters['theater_id'])) {
            $query->where('theaters.theater_id', $filters['theater_id']);
        }
        if (isset($filters['auditorium_id'])) {
            $query->where('auditoriums.aud_id', $filters['auditorium_id']);
        }
        if (isset($filters['show_id'])) {
            $query->where('shows.show_id', $filters['show_id']);
        }
        if (isset($filters['ticket_type_id'])) {
            $query->whereExists(function (Builder $subquery) use ($filters): void {
                $subquery->selectRaw('1')
                    ->from('ticket_types')
                    ->whereColumn('ticket_types.show_id', 'shows.show_id')
                    ->where('ticket_types.type_id', $filters['ticket_type_id']);
            });
        }
        if (isset($filters['booking_status'])) {
            $query->whereExists(function (Builder $subquery) use ($filters): void {
                $subquery->selectRaw('1')
                    ->from('bookings')
                    ->whereColumn('bookings.show_id', 'shows.show_id')
                    ->where('bookings.status', $filters['booking_status']);
            });
        }
        $this->applyDateFilters($query, $filters, 'shows.show_date');

        return $query;
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyDateFilters(Builder $query, array $filters, string $column): void
    {
        if (! isset($filters['from']) && ! isset($filters['to'])) {
            return;
        }

        if (str_contains($column, '(')) {
            if (isset($filters['from'])) {
                $query->whereRaw("DATE({$column}) >= ?", [$filters['from']]);
            }
            if (isset($filters['to'])) {
                $query->whereRaw("DATE({$column}) <= ?", [$filters['to']]);
            }

            return;
        }

        if (isset($filters['from'])) {
            $query->whereDate($column, '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate($column, '<=', $filters['to']);
        }
    }
}
