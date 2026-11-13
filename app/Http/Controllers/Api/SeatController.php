<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SeatRequest;
use App\Models\Auditorium;
use App\Models\Seat;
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

    public function store(SeatRequest $request): JsonResponse
    {
        $data = $request->validated();
        $seat = DB::transaction(function () use ($data) {
            $auditorium = Auditorium::query()
                ->whereKey($data['aud_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($auditorium->status !== 'active') {
                throw ValidationException::withMessages([
                    'aud_id' => ['Seats can only be added to active auditoriums.'],
                ]);
            }

            if ($auditorium->hasActiveShows()) {
                return null;
            }

            if ($auditorium->operationalSeats()->count() >= $auditorium->capacity) {
                throw ValidationException::withMessages([
                    'aud_id' => ['The auditorium has reached its configured capacity.'],
                ]);
            }

            return Seat::create($data);
        });

        if (! $seat) {
            return ApiResponse::error('Seats cannot be added while the auditorium has active shows.', 409);
        }

        return $this->created($seat, 'Seat created.');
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
