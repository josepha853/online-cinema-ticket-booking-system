<?php

namespace App\Http\Controllers\Api;

use App\Models\Movie;
use App\Models\Show;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicCatalogController
{
    public function show(Show $show): JsonResponse
    {
        if (! $show->isBookable()) {
            return ApiResponse::error('This show is no longer available.', 404);
        }

        return ApiResponse::success(
            $show->load('movie', 'auditorium.theater', 'ticketTypes'),
            'Show details retrieved.',
        );
    }

    public function movies(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'city' => ['sometimes', 'string', 'max:100'],
            'genre' => ['sometimes', 'string', 'max:80'],
            'language' => ['sometimes', 'string', 'max:80'],
            'date' => ['sometimes', 'date', 'after_or_equal:today'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ]);

        $shows = function (Builder|Relation $query) use ($filters): void {
            $query->where('status', 'scheduled')
                ->where(function (Builder $query): void {
                    $query->whereDate('show_date', '>', today())
                        ->orWhere(function (Builder $query): void {
                            $query->whereDate('show_date', today())
                                ->where('start_time', '>', now()->format('H:i:s'));
                        });
                })
                ->whereHas('auditorium', function (Builder $query) use ($filters): void {
                    $query->where('status', 'active')
                        ->whereHas('theater', function (Builder $query) use ($filters): void {
                            $query->where('status', 'active');
                            if (isset($filters['city'])) {
                                $query->where('city', $filters['city']);
                            }
                        });
                });

            if (isset($filters['date'])) {
                $query->whereDate('show_date', $filters['date']);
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

        if (isset($filters['date']) || isset($filters['city'])) {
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
}
