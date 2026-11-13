<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ShowRequest;
use App\Models\Auditorium;
use App\Models\Movie;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Services\ShowSeatInventory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShowController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(Show::query()->orderBy('show_date')->orderBy('start_time'), $request, 'Shows retrieved.');
    }

    public function show(Show $show): JsonResponse
    {
        return ApiResponse::success($show, 'Show retrieved.');
    }

    public function store(ShowRequest $request, ShowSeatInventory $inventory): JsonResponse
    {
        $data = $request->validated();

        $show = DB::transaction(function () use ($data, $inventory) {
            $auditorium = Auditorium::where('aud_id', $data['aud_id'])->lockForUpdate()->firstOrFail();

            if ($auditorium->status !== 'active') {
                throw ValidationException::withMessages([
                    'aud_id' => ['Shows can only be scheduled in active auditoriums.'],
                ]);
            }

            if ($auditorium->theater()->where('status', 'active')->doesntExist()) {
                throw ValidationException::withMessages([
                    'aud_id' => ['Shows can only be scheduled in active theaters.'],
                ]);
            }

            $movie = Movie::query()->whereKey($data['movie_id'])->lockForUpdate()->firstOrFail();
            if ($movie->status !== 'active') {
                throw ValidationException::withMessages([
                    'movie_id' => ['Shows can only be scheduled for active movies.'],
                ]);
            }

            [$data['end_time'], $startsAt, $endsAt] = $this->resolveTimes($data, $movie, $data['end_time'] ?? null);
            $this->assertNoOverlap($data, $startsAt, $endsAt);

            $show = Show::create($data);
            $inventory->initialize($show);

            return $show;
        });

        return $this->created($show, 'Show created.');
    }

    public function update(ShowRequest $request, Show $show): JsonResponse
    {
        $data = $request->validated();
        $scheduleFieldsChanged = collect(['movie_id', 'show_date', 'start_time'])
            ->contains(fn ($field) => array_key_exists($field, $data));

        $result = DB::transaction(function () use (&$data, $scheduleFieldsChanged, $show) {
            $lockedShow = Show::query()->whereKey($show->getKey())->lockForUpdate()->firstOrFail();
            $schedule = array_merge([
                'movie_id' => $lockedShow->movie_id,
                'aud_id' => $lockedShow->aud_id,
                'show_date' => $lockedShow->show_date->toDateString(),
                'start_time' => $lockedShow->start_time,
                'end_time' => $lockedShow->end_time,
                'status' => $lockedShow->status,
            ], $data);

            if ((int) $schedule['aud_id'] !== (int) $lockedShow->aud_id) {
                return 'auditorium';
            }

            $auditorium = Auditorium::where('aud_id', $schedule['aud_id'])->lockForUpdate()->firstOrFail();

            if ($auditorium->status !== 'active') {
                throw ValidationException::withMessages([
                    'aud_id' => ['Shows can only be scheduled in active auditoriums.'],
                ]);
            }

            if ($auditorium->theater()->where('status', 'active')->doesntExist()) {
                throw ValidationException::withMessages([
                    'aud_id' => ['Shows can only be scheduled in active theaters.'],
                ]);
            }

            $movie = Movie::query()->whereKey($schedule['movie_id'])->lockForUpdate()->firstOrFail();
            if ($schedule['status'] === 'scheduled' && $movie->status !== 'active') {
                throw ValidationException::withMessages([
                    'movie_id' => ['Shows can only be scheduled for active movies.'],
                ]);
            }

            $providedEndTime = $data['end_time'] ?? null;
            if ($scheduleFieldsChanged || $providedEndTime !== null) {
                [$schedule['end_time'], $startsAt, $endsAt] = $this->resolveTimes($schedule, $movie, $providedEndTime);
                $data['end_time'] = $schedule['end_time'];
            } else {
                $startsAt = Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    $schedule['show_date'].' '.$schedule['start_time']
                );
                $endsAt = $lockedShow->endsAt();
            }

            if ($schedule['status'] === 'scheduled' && ! $startsAt->isFuture()) {
                throw ValidationException::withMessages([
                    'show_date' => ['A show must be scheduled to start in the future.'],
                ]);
            }

            if (
                $schedule['status'] === 'scheduled'
                && ($scheduleFieldsChanged || $lockedShow->status !== 'scheduled' || $providedEndTime !== null)
            ) {
                $this->assertNoOverlap($schedule, $startsAt, $endsAt, $show);
            }

            if ($schedule['status'] === 'cancelled' && $lockedShow->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'status' => ['Shows with bookings must use the cancellation workflow.'],
                ]);
            }

            $lockedShow->update($data);

            if ($lockedShow->status !== 'scheduled') {
                ShowSeat::query()
                    ->where('show_id', $lockedShow->getKey())
                    ->where('status', 'held')
                    ->update([
                        'status' => 'available',
                        'hold_expires_at' => null,
                        'held_by' => null,
                    ]);
            }

            return true;
        });

        if ($result === 'auditorium') {
            return ApiResponse::error('A show cannot be moved to another auditorium after its seat inventory is created.', 409);
        }

        return $this->updated($show, 'Show updated.');
    }

    public function destroy(Show $show): JsonResponse
    {
        $cancelled = DB::transaction(function () use ($show): bool {
            $lockedShow = Show::query()->whereKey($show->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedShow->bookings()->exists()) {
                return false;
            }

            $lockedShow->update(['status' => 'cancelled']);
            ShowSeat::query()
                ->where('show_id', $lockedShow->getKey())
                ->where('status', 'held')
                ->update([
                    'status' => 'available',
                    'hold_expires_at' => null,
                    'held_by' => null,
                ]);

            return true;
        });

        if (! $cancelled) {
            return ApiResponse::error('Shows with bookings must use the cancellation workflow.', 409);
        }

        return $this->updated($show, 'Show cancelled.');
    }

    private function resolveTimes(array $schedule, Movie $movie, ?string $providedEndTime = null): array
    {
        $startsAt = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $schedule['show_date'].' '.$schedule['start_time']
        );

        if (! $startsAt->isFuture()) {
            throw ValidationException::withMessages([
                'show_date' => ['A show must be scheduled to start in the future.'],
            ]);
        }

        $durationMinutes = (int) $movie->duration + (int) config('cinema.show_buffer_minutes', 15);
        if ($durationMinutes < 1 || $durationMinutes >= 1440) {
            throw ValidationException::withMessages([
                'movie_id' => ['The movie duration and show buffer must total less than 24 hours.'],
            ]);
        }

        $endsAt = $startsAt->copy()->addMinutes($durationMinutes);
        $endTime = $endsAt->format('H:i:s');

        if ($providedEndTime !== null && $providedEndTime !== $endTime) {
            throw ValidationException::withMessages([
                'end_time' => ['The end time is calculated from the movie duration and configured show buffer.'],
            ]);
        }

        return [$endTime, $startsAt, $endsAt];
    }

    private function assertNoOverlap(
        array $schedule,
        Carbon $startsAt,
        Carbon $endsAt,
        ?Show $ignore = null
    ): void {
        $shows = Show::query()
            ->where('aud_id', $schedule['aud_id'])
            ->where('status', '!=', 'cancelled')
            ->whereDate('show_date', '>=', $startsAt->copy()->subDay()->toDateString())
            ->whereDate('show_date', '<=', $endsAt->toDateString())
            ->get(['show_id', 'show_date', 'start_time', 'end_time']);

        foreach ($shows as $existingShow) {
            if ($ignore && $existingShow->getKey() === $ignore->getKey()) {
                continue;
            }

            $existingStart = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $existingShow->show_date->toDateString().' '.$existingShow->start_time
            );
            $existingEnd = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $existingShow->show_date->toDateString().' '.$existingShow->end_time
            );
            if ($existingEnd->lessThanOrEqualTo($existingStart)) {
                $existingEnd->addDay();
            }

            if ($startsAt->lessThan($existingEnd) && $existingStart->lessThan($endsAt)) {
                throw ValidationException::withMessages([
                    'start_time' => ['This show overlaps another show in the same auditorium.'],
                ]);
            }
        }
    }
}
