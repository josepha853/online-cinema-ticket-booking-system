<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingConflictException;
use App\Http\Requests\Api\CancelBookingRequest;
use App\Http\Requests\Api\CreateBookingRequest;
use App\Http\Requests\Api\QuoteBookingRequest;
use App\Http\Requests\Api\RescheduleBookingRequest;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Show;
use App\Services\BookingService;
use App\Services\ReschedulingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookingController extends CatalogController
{
    public function quote(QuoteBookingRequest $request, Show $show, BookingService $bookings): JsonResponse
    {
        try {
            $data = $request->validated();
            $quote = $bookings->quote(
                $request->user(),
                $show,
                $data['items'],
                $data['promotion_code'] ?? null,
                (int) ($data['loyalty_points'] ?? 0),
            );
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        return ApiResponse::success($quote, 'Checkout quote retrieved.');
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Booking::class);
        $query = Booking::query()
            ->with(
                'show.movie',
                'show.auditorium.theater',
                'items.ticketType',
                'items.showSeat.seat',
                'items.ticket',
                'payments',
                'cancellations',
                'refunds',
            )
            ->orderByDesc('booking_id');

        if ($request->user()->role !== 'admin') {
            $query->where('user_id', $request->user()->getKey());
        }

        return $this->listing($query, $request, 'Bookings retrieved.');
    }

    public function store(CreateBookingRequest $request, Show $show, BookingService $bookings): JsonResponse
    {
        try {
            $data = $request->validated();
            $result = $bookings->createPending(
                $request->user(),
                $show,
                $data['items'],
                $data['idempotency_key'],
                $data['promotion_code'] ?? null,
                (int) ($data['loyalty_points'] ?? 0),
            );
        } catch (BookingConflictException $exception) {
            AuditLog::query()->create([
                'user_id' => $request->user()->getKey(),
                'action' => 'booking.create_rejected',
                'target_table' => 'shows',
                'target_id' => (string) $show->getKey(),
                'details' => ['result' => 'rejected'],
                'created_at' => now(),
            ]);

            return ApiResponse::error($exception->getMessage(), 409);
        }

        return ApiResponse::success(
            $result['booking'],
            $result['created'] ? 'Booking created.' : 'Existing booking returned for this request.',
            $result['created'] ? 201 : 200,
        );
    }

    public function show(Booking $booking): JsonResponse
    {
        Gate::authorize('view', $booking);

        return ApiResponse::success(
            $booking->load(
                'show.movie',
                'items.ticketType',
                'items.showSeat.seat',
                'items.ticket',
                'payments',
                'cancellations',
                'refunds',
                'reschedulingRequests.oldShow',
                'reschedulingRequests.newShow',
                'statusHistory',
            ),
            'Booking retrieved.',
        );
    }

    public function destroy(CancelBookingRequest $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        Gate::authorize('cancel', $booking);

        try {
            $cancelled = $bookings->cancelBooking($booking, $request->user(), $request->validated('reason'));
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        return ApiResponse::success(
            $cancelled,
            $cancelled->status === 'expired' ? 'Booking hold expired and was released.' : 'Booking cancelled.',
        );
    }

    public function reschedule(
        RescheduleBookingRequest $request,
        Booking $booking,
        ReschedulingService $rescheduling,
    ): JsonResponse {
        Gate::authorize('cancel', $booking);

        try {
            $data = $request->validated();
            $result = $rescheduling->reschedule(
                $booking,
                $request->user(),
                $data['show_id'],
                $data['items'],
                $data['idempotency_key'],
                $data['reason'] ?? null,
            );
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        return ApiResponse::success(
            [
                'booking' => $result['booking'],
                'rescheduling_request' => $result['request'],
            ],
            $result['created'] ? 'Booking rescheduled.' : 'Existing rescheduling request returned.',
            $result['created'] ? 201 : 200,
        );
    }
}
