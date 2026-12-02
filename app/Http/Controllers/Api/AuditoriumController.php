<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\AuditoriumRequest;
use App\Models\Auditorium;
use App\Models\Theater;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuditoriumController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(
            Auditorium::query()->orderBy('aud_id'),
            $request,
            'Auditoriums retrieved.'
        );
    }

    public function show(Auditorium $auditorium): JsonResponse
    {
        return ApiResponse::success([
            ...$auditorium->toArray(),
            'has_active_shows' => $auditorium->hasActiveShows(),
        ], 'Auditorium retrieved.');
    }

    public function store(AuditoriumRequest $request): JsonResponse
    {
        $data = $request->validated();
        $theater = Theater::query()->findOrFail($data['theater_id']);
        if ($theater->status !== 'active') {
            return ApiResponse::error('Auditoriums can only be added to active theaters.', 409);
        }

        return $this->created(Auditorium::create($data), 'Auditorium created.');
    }

    public function update(AuditoriumRequest $request, Auditorium $auditorium): JsonResponse
    {
        $data = $request->validated();
        $changed = DB::transaction(function () use ($data, $auditorium): bool {
            $lockedAuditorium = Auditorium::query()
                ->whereKey($auditorium->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedAuditorium->hasActiveShows()
                && collect(['theater_id', 'capacity', 'status'])->contains(
                    fn ($field) => array_key_exists($field, $data) && $data[$field] != $lockedAuditorium->{$field}
                )
            ) {
                return false;
            }

            if (isset($data['capacity'])) {
                $seatCount = $lockedAuditorium->operationalSeats()->count();
                if ($seatCount > 0 && $seatCount !== (int) $data['capacity']) {
                    throw ValidationException::withMessages([
                        'capacity' => ['Auditorium capacity must match the configured individual seats.'],
                    ]);
                }

                $activeLayout = $lockedAuditorium->seatingLayouts()->where('status', 'active')->orderByDesc('version')->first();
                $layoutSeatCount = collect($activeLayout?->layout_data['rows'] ?? [])
                    ->sum(fn ($row) => count($row['seats'] ?? []));
                if ($activeLayout && $layoutSeatCount !== (int) $data['capacity']) {
                    throw ValidationException::withMessages([
                        'capacity' => ['Auditorium capacity must match the active seating layout.'],
                    ]);
                }
            }

            $lockedAuditorium->update($data);

            return true;
        });

        if (! $changed) {
            return ApiResponse::error('Auditorium capacity, theater, and status cannot change while it has active shows.', 409);
        }

        return $this->updated($auditorium, 'Auditorium updated.');
    }

    public function destroy(Auditorium $auditorium): JsonResponse
    {
        $deactivated = DB::transaction(function () use ($auditorium): bool {
            $lockedAuditorium = Auditorium::query()
                ->whereKey($auditorium->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAuditorium->hasActiveShows()) {
                return false;
            }

            $lockedAuditorium->update(['status' => 'inactive']);

            return true;
        });

        if (! $deactivated) {
            return ApiResponse::error('An auditorium with active shows cannot be deactivated.', 409);
        }

        return ApiResponse::success($auditorium->refresh(), 'Auditorium deactivated.');
    }
}
