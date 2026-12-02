<?php

namespace App\Http\Controllers\Api;

use App\Models\Movie;
use App\Models\Show;
use App\Models\Theater;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicCatalogController
{
    public function filters(): JsonResponse
    {
        $theaters = Theater::query()
            ->where('status', 'active')
            ->whereHas('auditoriums', function (Builder $query): void {
                $query->where('status', 'active')
                    ->whereHas('shows', fn (Builder $showQuery) => $this->constrainAvailableShows($showQuery));
            })
            ->orderBy('city')
            ->orderBy('name')
            ->get(['theater_id', 'name', 'city']);

        $movies = Movie::query()
            ->where('status', 'active')
            ->whereHas('shows', fn (Builder $query) => $this->constrainAvailableShows($query))
            ->get(['genre', 'language']);

        $showtimes = Show::query()
            ->where(fn (Builder $query) => $this->constrainAvailableShows($query))
            ->orderBy('start_time')
            ->pluck('start_time')
            ->map(fn (string $time) => substr($time, 0, 5))
            ->unique()
            ->values();

        return ApiResponse::success([
            'cities' => $theaters->pluck('city')->unique()->values(),
            'theaters' => $theaters,
            'genres' => $movies->pluck('genre')->filter()->unique()->sort()->values(),
            'languages' => $movies->pluck('language')->filter()->unique()->sort()->values(),
            'showtimes' => $showtimes,
        ], 'Catalog filters retrieved.');
    }

    public function show(Show $show): JsonResponse
    {
        if (! $show->isBookable()) {
            return ApiResponse::error('This show is no longer available.', 404);
        }

        return ApiResponse::success(
            $show->load('movie', 'auditorium.theater', 'auditorium.activeLayout', 'ticketTypes'),
            'Show details retrieved.',
        );
    }

    public function movies(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'city' => ['sometimes', 'string', 'max:100'],
            'theater_id' => ['sometimes', 'integer', 'min:1', 'exists:theaters,theater_id'],
            'genre' => ['sometimes', 'string', 'max:80'],
            'language' => ['sometimes', 'string', 'max:80'],
            'date' => ['sometimes', 'date', 'after_or_equal:today'],
            'time' => ['sometimes', 'date_format:H:i'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ]);

        $shows = function (Builder|Relation $query) use ($filters): void {
            $this->constrainAvailableShows($query, $filters);

            if (isset($filters['date'])) {
                $query->whereDate('show_date', $filters['date']);
            }

            if (isset($filters['time'])) {
                $query->whereTime('start_time', $filters['time'].':00');
            }
        };

        $query = Movie::query()
            ->where('status', 'active')
            ->with([
                'shows' => $shows,
                'shows.auditorium.theater',
                'shows.ticketTypes',
            ])
            ->orderBy('title');

        if (isset($filters['date']) || isset($filters['city']) || isset($filters['theater_id']) || isset($filters['time'])) {
            $query->whereHas('shows', $shows);
        }

        if (isset($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function (Builder $query) use ($search): void {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('genre', 'like', '%'.$search.'%')
                    ->orWhere('cast', 'like', '%'.$search.'%');
            });
        }

        foreach (['genre', 'language'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return ApiResponse::paginated(
            $query->paginate($filters['per_page'] ?? 12),
            'Movies retrieved.'
        );
    }

    private function constrainAvailableShows(Builder|Relation $query, array $filters = []): void
    {
        $query->where('status', 'scheduled')
            ->where(function (Builder $query): void {
                $query->whereDate('show_date', '>', today())
                    ->orWhere(function (Builder $query): void {
                        $query->whereDate('show_date', today())
                            ->where('start_time', '>', now()->format('H:i:s'));
                    });
            })
            ->whereHas('movie', fn (Builder $movieQuery) => $movieQuery->where('status', 'active'))
            ->whereHas('auditorium', function (Builder $query) use ($filters): void {
                $query->where('status', 'active')
                    ->whereHas('theater', function (Builder $query) use ($filters): void {
                        $query->where('status', 'active');
                        if (isset($filters['city'])) {
                            $query->where('city', $filters['city']);
                        }
                        if (isset($filters['theater_id'])) {
                            $query->where('theater_id', $filters['theater_id']);
                        }
                    });
            });
    }
}
