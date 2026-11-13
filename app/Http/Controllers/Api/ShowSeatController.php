<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Show;
use App\Services\BookingService;
use App\Services\ShowSeatInventory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShowSeatController extends Controller
{
    public function index(Show $show, ShowSeatInventory $inventory, BookingService $bookings): JsonResponse
    {
        $bookings->expirePendingBookings((int) $show->getKey());

        $seats = DB::transaction(function () use ($show, $inventory) {
            $lockedShow = Show::query()->whereKey($show->getKey())->lockForUpdate()->firstOrFail();
            $inventory->releaseExpired($lockedShow->getKey());
            $inventory->initialize($lockedShow);

            return $lockedShow->showSeats()
                ->with('seat')
                ->orderBy('show_seat_id')
                ->get();
        });

        return ApiResponse::success($seats, 'Show seat availability retrieved.');
    }

    public function hold(
        Request $request,
        Show $show,
        ShowSeatInventory $inventory,
        BookingService $bookings,
    ): JsonResponse
    {
        $data = $request->validate([
            'seat_ids' => ['required', 'array', 'min:1'],
            'seat_ids.*' => ['required', 'integer', 'distinct', 'exists:seats,seat_id'],
        ]);

        $bookings->expirePendingBookings((int) $show->getKey());
        $heldSeats = $inventory->hold($show, $request->user(), $data['seat_ids']);

        if ($heldSeats === null) {
            return ApiResponse::error('One or more selected seats are no longer available.', 409);
        }

        return ApiResponse::success(
            $heldSeats,
            'Seats held temporarily; see hold_expires_at for the expiry.',
            201
        );
    }

    public function release(Request $request, Show $show, ShowSeatInventory $inventory): JsonResponse
    {
        $released = $inventory->releaseForUser($show, $request->user());

        return ApiResponse::success(['released_count' => $released], 'Your seat holds have been released.');
    }
}
