<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SeatingLayoutRequest;
use App\Models\Auditorium;
use App\Models\Seat;
use App\Models\SeatingLayout;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

            $data['version'] ??= (int) $auditorium->seatingLayouts()->max('version') + 1;

            if (($data['status'] ?? 'active') === 'active') {
                if ($auditorium->hasActiveShows()) {
                    return null;
                }

                $auditorium->seatingLayouts()
                    ->where('status', 'active')
                    ->update(['status' => 'inactive']);
            }

            $this->syncAndValidateSeats($auditorium, $data['layout_data']);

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

            $layoutData = $data['layout_data'] ?? $seatingLayout->layout_data;
            $this->syncAndValidateSeats($auditorium, $layoutData);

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

    /**
     * Create seats missing from a layout, then reject any remaining operational-seat mismatch.
     *
     * @param array{rows: array<int, array{label: string, seats: array<int, int>}>} $layoutData
     */
    private function syncAndValidateSeats(Auditorium $auditorium, array $layoutData): void
    {
        $rows = $layoutData['rows'] ?? [];
        $seatCount = collect($rows)->sum(fn (array $row): int => count($row['seats'] ?? []));

        if ($seatCount !== $auditorium->capacity) {
            throw ValidationException::withMessages([
                'layout_data' => ['The seating layout must contain exactly the auditorium capacity in seats.'],
            ]);
        }

        $expectedPositions = [];
        foreach ($rows as $row) {
            foreach ($row['seats'] as $seatNumber) {
                $seat = Seat::firstOrCreate(
                    [
                        'aud_id' => $auditorium->getKey(),
                        'row_label' => $row['label'],
                        'seat_number' => $seatNumber,
                    ],
                    [
                        'seat_type' => 'standard',
                        'status' => 'available',
                    ]
                );

                if ($seat->status === 'inactive') {
                    $seat->update(['status' => 'available']);
                }

                $expectedPositions[$row['label'].':'.$seatNumber] = true;
            }
        }

        $existingSeats = $auditorium->operationalSeats()->get(['row_label', 'seat_number']);
        if ($existingSeats->count() !== count($expectedPositions)) {
            throw ValidationException::withMessages([
                'layout_data' => ['The seating layout must match the auditorium individual seat records.'],
            ]);
        }

        foreach ($existingSeats as $seat) {
            if (! isset($expectedPositions[$seat->row_label.':'.$seat->seat_number])) {
                throw ValidationException::withMessages([
                    'layout_data' => ['The seating layout must match the auditorium individual seat records.'],
                ]);
            }
        }
    }
}
