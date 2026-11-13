<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SeatingLayoutRequest;
use App\Models\Auditorium;
use App\Models\SeatingLayout;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SeatingLayoutController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(
            SeatingLayout::query()->orderBy('layout_id'),
            $request,
            'Seating layouts retrieved.'
        );
    }

    public function show(SeatingLayout $seatingLayout): JsonResponse
    {
        return ApiResponse::success($seatingLayout, 'Seating layout retrieved.');
    }

    public function store(SeatingLayoutRequest $request): JsonResponse
    {
        $data = $request->validated();
        $layout = DB::transaction(function () use ($data) {
            $auditorium = Auditorium::query()
                ->whereKey($data['aud_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($auditorium->status !== 'active') {
                return null;
            }

            if (($data['status'] ?? 'active') === 'active') {
                if ($auditorium->hasActiveShows()) {
                    return null;
                }

                $auditorium->seatingLayouts()
                    ->where('status', 'active')
                    ->update(['status' => 'inactive']);
            }

            return SeatingLayout::create($data);
        });

        if (! $layout) {
            return ApiResponse::error('An active layout can only be added to an active auditorium without active shows.', 409);
        }

        return $this->created($layout, 'Seating layout created.');
    }

    public function update(SeatingLayoutRequest $request, SeatingLayout $seatingLayout): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['aud_id']) && (int) $data['aud_id'] !== (int) $seatingLayout->aud_id) {
            return ApiResponse::error('A seating layout cannot be moved to another auditorium.', 409);
        }

        $updated = DB::transaction(function () use ($data, $seatingLayout): bool {
            $auditorium = $seatingLayout->auditorium()
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->hasActiveShowsOrBookings($auditorium)) {
                return false;
            }

            if (($data['status'] ?? $seatingLayout->status) === 'active') {
                $auditorium->seatingLayouts()
                    ->where('status', 'active')
                    ->where('layout_id', '!=', $seatingLayout->getKey())
                    ->update(['status' => 'inactive']);
            }

            $seatingLayout->update($data);

            return true;
        });

        if (! $updated) {
            return ApiResponse::error('This layout cannot be changed while shows are active or have booking history.', 409);
        }

        return $this->updated($seatingLayout, 'Seating layout updated.');
    }

    public function destroy(SeatingLayout $seatingLayout): JsonResponse
    {
        $deactivated = DB::transaction(function () use ($seatingLayout): bool {
            $auditorium = $seatingLayout->auditorium()
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->hasActiveShowsOrBookings($auditorium)) {
                return false;
            }

            $seatingLayout->update(['status' => 'inactive']);

            return true;
        });

        if (! $deactivated) {
            return ApiResponse::error('This layout cannot be deactivated while shows are active or have booking history.', 409);
        }

        return ApiResponse::success($seatingLayout->refresh(), 'Seating layout deactivated.');
    }

    private function hasActiveShowsOrBookings(Auditorium $auditorium): bool
    {
        return $auditorium->hasActiveShows()
            || $auditorium->shows()->whereHas('bookings')->exists();
    }
}
