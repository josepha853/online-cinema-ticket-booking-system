<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\TicketTypeRequest;
use App\Models\Show;
use App\Models\TicketType;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TicketTypeController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(
            TicketType::query()->orderBy('type_id'),
            $request,
            'Ticket types retrieved.'
        );
    }

    public function show(TicketType $ticketType): JsonResponse
    {
        return ApiResponse::success($ticketType, 'Ticket type retrieved.');
    }

    public function store(TicketTypeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $ticketType = DB::transaction(function () use ($data) {
            $show = Show::query()->whereKey($data['show_id'])->lockForUpdate()->firstOrFail();
            if (! $show->isBookable()) {
                return null;
            }

            return TicketType::create($data);
        });

        if (! $ticketType) {
            return ApiResponse::error('Ticket types can only be added to shows accepting bookings.', 409);
        }

        return $this->created($ticketType, 'Ticket type created.');
    }

    public function update(TicketTypeRequest $request, TicketType $ticketType): JsonResponse
    {
        $data = $request->validated();
        $currentShowId = $ticketType->show_id;
        $targetShowId = $data['show_id'] ?? $currentShowId;
        $result = DB::transaction(function () use ($data, $ticketType, $currentShowId, $targetShowId) {
            $showIds = collect([$currentShowId, $targetShowId])->unique()->sort()->values();
            $shows = Show::query()
                ->whereIn('show_id', $showIds)
                ->orderBy('show_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('show_id');
            $lockedType = TicketType::query()->whereKey($ticketType->getKey())->lockForUpdate()->firstOrFail();

            if ((string) $lockedType->show_id !== (string) $currentShowId) {
                return 'retry';
            }

            if ($targetShowId != $lockedType->show_id && $lockedType->bookingItems()->exists()) {
                return 'history';
            }

            $show = $shows->get($targetShowId);
            if (! $show) {
                return 'closed';
            }
            if (! $show->isBookable()) {
                return 'closed';
            }

            $bookingItems = $lockedType->bookingItems();
            $hasBookingHistory = $bookingItems->exists();
            if (
                $hasBookingHistory
                && array_key_exists('price', $data)
                && number_format((float) $data['price'], 2, '.', '') !== $lockedType->price
            ) {
                return 'price';
            }

            $allocated = (clone $bookingItems)
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->count();
            $total = (int) ($data['quantity_total'] ?? $lockedType->quantity_total);
            $remaining = (int) ($data['quantity_remaining'] ?? $lockedType->quantity_remaining);
            if ($total < $allocated + $remaining) {
                return 'inventory';
            }

            $lockedType->update($data);

            return true;
        });

        if ($result === 'price') {
            return ApiResponse::error('Ticket prices with booking history cannot be changed.', 409);
        }
        if ($result === 'history') {
            return ApiResponse::error('Ticket types with booking history cannot be moved to another show.', 409);
        }
        if ($result === 'retry') {
            return ApiResponse::error('Ticket type changed during the update. Please reload and try again.', 409);
        }
        if ($result === 'closed') {
            return ApiResponse::error('Ticket inventory cannot be changed for a show that is not accepting bookings.', 409);
        }
        if ($result === 'inventory') {
            return ApiResponse::error('Total inventory cannot be lower than allocated tickets plus remaining inventory.', 409);
        }

        return $this->updated($ticketType, 'Ticket type updated.');
    }

    public function destroy(TicketType $ticketType): JsonResponse
    {
        $showId = $ticketType->show_id;
        $deleted = DB::transaction(function () use ($ticketType, $showId): bool {
            Show::query()->whereKey($showId)->lockForUpdate()->firstOrFail();
            $lockedType = TicketType::query()->whereKey($ticketType->getKey())->lockForUpdate()->firstOrFail();
            if ((string) $lockedType->show_id !== (string) $showId) {
                return false;
            }

            if ($lockedType->bookingItems()->exists()) {
                return false;
            }

            $lockedType->delete();

            return true;
        });

        if (! $deleted) {
            return ApiResponse::error('Ticket types with booking history cannot be deleted.', 409);
        }

        return ApiResponse::success(null, 'Ticket type deleted.');
    }
}
