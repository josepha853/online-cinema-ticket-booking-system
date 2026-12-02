<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingConflictException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Cancellation;
use App\Models\Payment;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\TicketCheckin;
use App\Models\TicketType;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffOperationsController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $staffId = $request->user()->getKey();

        // 1. Tickets Checked by this staff
        $ticketsChecked = TicketCheckin::query()->where('staff_id', $staffId)->count();
        $checkedToday = TicketCheckin::query()->where('staff_id', $staffId)->whereDate('checked_in_at', today())->count();

        // 2. Group Bookings count (bookings with >= 5 items or created by staff)
        $groupBookingsCount = Booking::query()
            ->whereHas('items', fn ($q) => $q, '>=', 5)
            ->count();

        // 3. Pending Requests (cancellations or unconfirmed bookings)
        $pendingRequests = Cancellation::query()->where('status', 'pending')->count();

        // 4. Cash Collected (RWF)
        $cashCollected = (float) Payment::query()
            ->where('method', 'cash')
            ->where('status', 'paid')
            ->sum('amount');

        // Recent checkins
        $recentCheckins = TicketCheckin::query()
            ->where('staff_id', $staffId)
            ->with([
                'ticket.bookingItem.booking.show.movie',
                'ticket.bookingItem.showSeat.seat',
            ])
            ->orderByDesc('checked_in_at')
            ->limit(10)
            ->get();

        return ApiResponse::success([
            'tickets_checked' => $ticketsChecked,
            'checked_today' => $checkedToday,
            'group_bookings_count' => $groupBookingsCount,
            'pending_requests_count' => $pendingRequests,
            'cash_collected' => $cashCollected,
            'recent_checkins' => $recentCheckins,
        ], 'Staff dashboard retrieved.');
    }

    public function checkIns(Request $request): JsonResponse
    {
        $input = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $checkins = TicketCheckin::query()
            ->where('staff_id', $request->user()->getKey())
            ->with([
                'ticket.bookingItem.booking.show.movie',
                'ticket.bookingItem.showSeat.seat',
            ])
            ->orderByDesc('checked_in_at')
            ->paginate($input['per_page'] ?? 25);

        return ApiResponse::paginated($checkins, 'Staff check-in history retrieved.');
    }

    public function shows(): JsonResponse
    {
        $shows = Show::query()
            ->where('status', 'scheduled')
            ->whereDate('show_date', '>=', today()->subDays(1))
            ->with(['movie', 'auditorium.theater', 'ticketTypes'])
            ->orderBy('show_date')
            ->orderBy('start_time')
            ->limit(100)
            ->get();

        return ApiResponse::success($shows, 'Shows retrieved for staff.');
    }

    public function createGroupBooking(Request $request, BookingService $bookingService): JsonResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'organization_name' => ['nullable', 'string', 'max:150'],
            'show_id' => ['required', 'integer', 'exists:shows,show_id'],
            'seat_ids' => ['required', 'array', 'min:1'],
            'seat_ids.*' => ['required', 'integer'],
            'ticket_type_id' => ['required', 'integer', 'exists:ticket_types,type_id'],
            'payment_method' => ['required', 'string', 'in:cash'],
        ]);

        $staff = $request->user();
        $show = Show::findOrFail($data['show_id']);
        $ticketType = TicketType::where('show_id', $show->getKey())->findOrFail($data['ticket_type_id']);

        // Find or create customer
        $email = $data['customer_email'] ? strtolower(trim($data['customer_email'])) : 'group_'.Str::random(8).'@cinema.local';
        $customer = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $data['customer_name'] . ($data['organization_name'] ? " ({$data['organization_name']})" : ''),
                'password' => bcrypt(Str::random(32)),
                'role' => User::ROLE_CUSTOMER,
                'status' => 'active',
                'phone' => $data['customer_phone'] ?? null,
            ]
        );

        $items = array_map(fn ($seatId) => [
            'seat_id' => (int) $seatId,
            'ticket_type_id' => (int) $ticketType->getKey(),
        ], $data['seat_ids']);

        $idempotencyKey = 'grp_' . Str::uuid()->toString();

        try {
            $created = DB::transaction(function () use (
                $customer,
                $show,
                $items,
                $idempotencyKey,
                $data,
                $staff,
                $ticketType
            ) {
                // Ensure seats are available
                $showSeats = ShowSeat::query()
                    ->where('show_id', $show->getKey())
                    ->whereIn('seat_id', $data['seat_ids'])
                    ->lockForUpdate()
                    ->get();

                if ($showSeats->count() !== count($data['seat_ids'])) {
                    throw new BookingConflictException('Some requested seats do not exist in this show.');
                }

                foreach ($showSeats as $seat) {
                    if ($seat->status !== 'available') {
                        throw new BookingConflictException("Seat ID #{$seat->seat_id} is already {$seat->status}.");
                    }
                }

                // Check ticket inventory
                if ($ticketType->quantity_remaining < count($items)) {
                    throw new BookingConflictException('Not enough tickets remaining for this ticket type.');
                }

                $subtotal = bcmul((string) $ticketType->price, (string) count($items), 2);
                $totalAmount = $subtotal;

                $booking = Booking::create([
                    'user_id' => $customer->getKey(),
                    'booking_reference' => 'GRP-' . strtoupper(Str::random(8)),
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => hash('sha256', $idempotencyKey),
                    'show_id' => $show->getKey(),
                    'subtotal' => $subtotal,
                    'booking_fee' => 0,
                    'currency' => 'RWF',
                    'total_amount' => $totalAmount,
                    'status' => $data['payment_method'] === 'cash' ? 'confirmed' : 'pending',
                    'created_at' => now(),
                ]);

                // Decrement inventory
                $ticketType->decrement('quantity_remaining', count($items));

                // Create items & tickets
                foreach ($showSeats as $seat) {
                    $seat->update(['status' => 'booked']);

                    $item = $booking->items()->create([
                        'ticket_type_id' => $ticketType->getKey(),
                        'show_seat_id' => $seat->getKey(),
                        'price' => $ticketType->price,
                        'status' => 'confirmed',
                    ]);

                    $item->ticket()->create([
                        'ticket_code' => (string) Str::uuid(),
                        'qr_token' => Str::random(64),
                        'status' => 'valid',
                    ]);
                }

                // If cash payment, mark payment as paid immediately
                if ($data['payment_method'] === 'cash') {
                    $booking->payments()->create([
                        'payment_reference' => 'CASH-' . strtoupper(Str::random(10)),
                        'idempotency_key' => 'pmt_' . Str::uuid(),
                        'method' => 'cash',
                        'amount' => $totalAmount,
                        'currency' => 'RWF',
                        'status' => 'paid',
                        'paid_at' => now(),
                    ]);
                }

                AuditLog::create([
                    'user_id' => $staff->getKey(),
                    'action' => 'staff.group_booking_created',
                    'target_table' => 'bookings',
                    'target_id' => (string) $booking->getKey(),
                    'details' => [
                        'customer' => $customer->name,
                        'seats_count' => count($items),
                        'payment_method' => $data['payment_method'],
                        'total' => $totalAmount,
                    ],
                    'created_at' => now(),
                ]);

                return $booking->load(['show.movie', 'items.ticket', 'items.showSeat.seat', 'payments']);
            });

            return ApiResponse::success($created, 'Group booking successfully created by staff.', 201);
        } catch (BookingConflictException $e) {
            return ApiResponse::error($e->getMessage(), 409);
        }
    }

    public function cashCollections(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->where('method', 'cash')
            ->with(['booking.user', 'booking.show.movie'])
            ->orderByDesc('payment_id');

        $status = $request->query('status');
        if ($status) {
            $query->where('status', $status);
        }

        return ApiResponse::paginated($query->paginate(20), 'Cash payments retrieved.');
    }

    public function collectCash(Request $request, Payment $payment, BookingService $bookings): JsonResponse
    {
        if ($payment->method !== 'cash') {
            return ApiResponse::error('Only cash payments can be collected here.', 422);
        }

        try {
            $collected = DB::transaction(function () use ($payment, $request, $bookings): Payment {
                $paymentSnapshot = Payment::query()->findOrFail($payment->getKey());
                $bookingSnapshot = Booking::query()->findOrFail($paymentSnapshot->booking_id);
                User::query()->whereKey($bookingSnapshot->user_id)->lockForUpdate()->firstOrFail();
                Show::query()->whereKey($bookingSnapshot->show_id)->lockForUpdate()->firstOrFail();
                $booking = Booking::query()
                    ->whereKey($bookingSnapshot->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $lockedPayment = Payment::query()
                    ->whereKey($paymentSnapshot->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($lockedPayment->status === 'paid') {
                    throw new BookingConflictException('This cash payment has already been collected.');
                }
                if ($lockedPayment->status !== 'pending') {
                    throw new BookingConflictException('This cash payment is no longer collectible.');
                }

                $lockedPayment->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);
                if ($booking->status === 'pending') {
                    $bookings->confirmPaidBooking($booking);
                } elseif ($booking->status !== 'confirmed') {
                    throw new BookingConflictException('This booking cannot be confirmed after cash collection.');
                }

                AuditLog::create([
                    'user_id' => $request->user()->getKey(),
                    'action' => 'staff.cash_collected',
                    'target_table' => 'payments',
                    'target_id' => (string) $lockedPayment->getKey(),
                    'details' => [
                        'amount' => $lockedPayment->amount,
                        'booking_id' => $lockedPayment->booking_id,
                    ],
                    'created_at' => now(),
                ]);

                return $lockedPayment;
            }, 3);
        } catch (BookingConflictException $exception) {
            return ApiResponse::error($exception->getMessage(), 409);
        }

        return ApiResponse::success($collected->fresh(['booking.user', 'booking.show.movie']), 'Cash payment successfully collected and marked paid.');
    }

    public function cancellations(Request $request): JsonResponse
    {
        $cancellations = Cancellation::query()
            ->with(['booking.user', 'booking.show.movie', 'requester'])
            ->orderByDesc('cancellation_id')
            ->paginate(20);

        return ApiResponse::paginated($cancellations, 'Cancellation requests retrieved.');
    }

    public function reviewCancellation(Request $request, Cancellation $cancellation): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'string', 'in:approve,reject'],
            'staff_note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($cancellation->status !== 'pending') {
            return ApiResponse::error('This cancellation request has already been processed.', 409);
        }

        DB::transaction(function () use ($cancellation, $data, $request) {
            if ($data['action'] === 'approve') {
                $cancellation->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                ]);

                $booking = $cancellation->booking;
                $booking->update(['status' => 'cancelled']);

                // Release seats and cancel tickets
                foreach ($booking->items as $item) {
                    $item->update(['status' => 'cancelled']);
                    if ($item->ticket) {
                        $item->ticket->update([
                            'status' => 'cancelled',
                            'cancelled_at' => now(),
                        ]);
                    }
                    if ($item->show_seat_id) {
                        ShowSeat::where('show_seat_id', $item->show_seat_id)->update(['status' => 'available']);
                    }
                }
            } else {
                $cancellation->update([
                    'status' => 'rejected',
                    'processed_at' => now(),
                ]);
            }

            AuditLog::create([
                'user_id' => $request->user()->getKey(),
                'action' => 'staff.cancellation_' . $data['action'],
                'target_table' => 'cancellations',
                'target_id' => (string) $cancellation->getKey(),
                'details' => [
                    'action' => $data['action'],
                    'staff_note' => $data['staff_note'] ?? null,
                ],
                'created_at' => now(),
            ]);
        });

        return ApiResponse::success($cancellation->fresh(['booking.user', 'booking.show.movie']), 'Cancellation request reviewed.');
    }
}
