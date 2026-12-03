<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SeatRequest;
use App\Models\Auditorium;
use App\Models\Seat;
use App\Models\SeatingLayout;
use App\Services\ShowSeatInventory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeatController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(Seat::query()->orderBy('seat_id'), $request, 'Seats retrieved.');
    }

    public function show(Seat $seat): JsonResponse
    {
        return ApiResponse::success($seat, 'Seat retrieved.');
    }

    public function store(SeatRequest $request, ShowSeatInventory $showSeatInventory): JsonResponse
    {
        $data = $request->validated();
        $result = DB::transaction(function () use ($data, $showSeatInventory): array {
            $auditorium = Auditorium::query()
                ->whereKey($data['aud_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($auditorium->status !== 'active') {
                throw ValidationException::withMessages([
                    'aud_id' => ['Seats can only be added to active auditoriums.'],
                ]);
            }

            $activeShows = $auditorium->activeShows()->get();
            if ($activeShows->isEmpty()) {
                if ($auditorium->operationalSeats()->count() >= $auditorium->capacity) {
                    throw ValidationException::withMessages([
                        'aud_id' => ['The auditorium has reached its configured capacity.'],
                    ]);
                }

                return [
                    'seat' => Seat::create($data),
                    'expanded' => false,
                    'synchronized' => false,
                ];
            }

            if (($data['status'] ?? 'available') === 'inactive') {
                throw ValidationException::withMessages([
                    'status' => ['A seat added during an active show must be operational.'],
                ]);
            }

            $layout = $auditorium->activeLayout()->lockForUpdate()->first();
            if (! $layout) {
                throw ValidationException::withMessages([
                    'aud_id' => ['An active seating layout is required before adding seats during a show.'],
                ]);
            }

            $layoutData = $layout->layout_data;
            $rows = $layoutData['rows'] ?? null;
            if (! is_array($rows)) {
                throw ValidationException::withMessages([
                    'aud_id' => ['The active seating layout must be repaired before adding a seat.'],
                ]);
            }

            $positions = [];
            $positionExists = false;
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['label'], $row['seats']) || ! is_array($row['seats'])) {
                    throw ValidationException::withMessages([
                        'aud_id' => ['The active seating layout must be repaired before adding a seat.'],
                    ]);
                }

                foreach ($row['seats'] as $seatNumber) {
                    $position = $row['label'].':'.(int) $seatNumber;
                    if (isset($positions[$position])) {
                        throw ValidationException::withMessages([
                            'aud_id' => ['The active seating layout contains duplicate seat positions.'],
                        ]);
                    }
                    $positions[$position] = true;
                }

                if ($row['label'] === $data['row_label']
                    && in_array((int) $data['seat_number'], array_map('intval', $row['seats']), true)) {
                    $positionExists = true;
                }
            }

            $capacity = (int) $auditorium->capacity;
            $existingSeats = $auditorium->operationalSeats()->get(['row_label', 'seat_number']);
            if (count($positions) !== $capacity
                || $existingSeats->count() > $capacity
                || $existingSeats->contains(fn (Seat $seat): bool => ! isset($positions[$seat->row_label.':'.$seat->seat_number]))) {
                throw ValidationException::withMessages([
                    'aud_id' => ['Existing seats must match the active layout before adding another seat.'],
                ]);
            }

            $expanded = false;
            if (! $positionExists) {
                if ($existingSeats->count() !== $capacity) {
                    throw ValidationException::withMessages([
                        'row_label' => ['Use an unused position from the active layout while the auditorium has spare capacity.'],
                    ]);
                }

                $rowFound = false;
                foreach ($rows as &$row) {
                    if ($row['label'] === $data['row_label']) {
                        $row['seats'][] = (int) $data['seat_number'];
                        sort($row['seats'], SORT_NUMERIC);
                        $rowFound = true;
                        break;
                    }
                }
                unset($row);

                if (! $rowFound) {
                    $rows[] = [
                        'label' => $data['row_label'],
                        'seats' => [(int) $data['seat_number']],
                    ];
                }

                $layoutData['rows'] = $rows;
                $layout->update(['status' => 'inactive']);
                SeatingLayout::create([
                    'aud_id' => $auditorium->getKey(),
                    'layout_name' => $layout->layout_name,
                    'layout_data' => $layoutData,
                    'version' => (int) $auditorium->seatingLayouts()->max('version') + 1,
                    'status' => 'active',
                ]);
                $auditorium->update(['capacity' => $capacity + 1]);
                $expanded = true;
            }

            $seatData = $data;
            $seatData['status'] = $data['status'] ?? 'available';
            $seat = Seat::create($seatData);

            foreach ($activeShows as $show) {
                $showSeatInventory->initialize($show);
            }
            $showSeatInventory->addSeatToShows($seat, $activeShows);

            return [
                'seat' => $seat,
                'expanded' => $expanded,
                'synchronized' => true,
            ];
        });

        $message = $result['expanded']
            ? 'Seat created; auditorium capacity and seating layout expanded, and active show inventories synchronized.'
            : ($result['synchronized']
                ? 'Seat created and active show inventories synchronized.'
                : 'Seat created.');

        return $this->created($result['seat'], $message);
    }

    public function update(SeatRequest $request, Seat $seat): JsonResponse
    {
        $data = $request->validated();
        $updated = DB::transaction(function () use ($data, $seat): bool {
            $currentSeat = Seat::query()->whereKey($seat->getKey())->lockForUpdate()->firstOrFail();
            $auditoriumIds = collect([$currentSeat->aud_id, $data['aud_id'] ?? $currentSeat->aud_id])
                ->unique()
                ->sort()
                ->values();
            $auditoriums = Auditorium::query()
                ->whereIn('aud_id', $auditoriumIds)
                ->orderBy('aud_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('aud_id');

            foreach ($auditoriums as $auditorium) {
                if ($auditorium->hasActiveShows()) {
                    return false;
                }
            }

            $physicalFields = ['aud_id', 'row_label', 'seat_number', 'seat_type'];
            $physicalChange = collect($physicalFields)->contains(
                fn ($field) => array_key_exists($field, $data) && $data[$field] != $currentSeat->{$field}
            );

            if ($physicalChange && $currentSeat->showSeats()->exists()) {
                return false;
            }

            $targetAuditoriumId = $data['aud_id'] ?? $currentSeat->aud_id;
            if ($targetAuditoriumId != $currentSeat->aud_id) {
                $targetAuditorium = $auditoriums->get($targetAuditoriumId);
                if ($targetAuditorium->status !== 'active') {
                    throw ValidationException::withMessages([
                        'aud_id' => ['Seats can only be moved to active auditoriums.'],
                    ]);
                }

                if ($targetAuditorium->operationalSeats()->count() >= $targetAuditorium->capacity) {
                    throw ValidationException::withMessages([
                        'aud_id' => ['The target auditorium has reached its configured capacity.'],
                    ]);
                }
            }

            $currentSeat->update($data);

            return true;
        });

        if (! $updated) {
            return ApiResponse::error('This seat cannot be changed while its auditorium has active shows or its show history must be preserved.', 409);
        }

        return $this->updated($seat, 'Seat updated.');
    }

    public function destroy(Seat $seat): JsonResponse
    {
        $deactivated = DB::transaction(function () use ($seat): bool {
            $auditorium = Auditorium::query()
                ->whereKey($seat->aud_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($auditorium->hasActiveShows()) {
                return false;
            }

            $seat->update(['status' => 'inactive']);

            return true;
        });

        if (! $deactivated) {
            return ApiResponse::error('A seat in an auditorium with active shows cannot be deactivated.', 409);
        }

        return ApiResponse::success($seat->refresh(), 'Seat deactivated.');
    }

}
