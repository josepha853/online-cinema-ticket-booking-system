<?php

namespace App\Http\Controllers\Api;

use App\Models\FavoriteMovie;
use App\Models\Movie;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteMovieController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        $favorites = FavoriteMovie::query()
            ->where('user_id', $request->user()->getKey())
            ->with('movie')
            ->orderByDesc('favorite_id');

        return $this->listing($favorites, $request, 'Favorite movies retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'movie_id' => ['required', 'integer', 'exists:movies,movie_id'],
        ]);
        $movie = Movie::query()
            ->whereKey($data['movie_id'])
            ->where('status', 'active')
            ->firstOrFail();
        $favorite = FavoriteMovie::query()->firstOrCreate(
            [
                'user_id' => $request->user()->getKey(),
                'movie_id' => $movie->getKey(),
            ],
            ['created_at' => now()],
        );

        return ApiResponse::success(
            $favorite->load('movie'),
            'Movie added to favorites.',
            $favorite->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function destroy(Request $request, Movie $movie): JsonResponse
    {
        FavoriteMovie::query()
            ->where('user_id', $request->user()->getKey())
            ->where('movie_id', $movie->getKey())
            ->delete();

        return ApiResponse::success(null, 'Movie removed from favorites.');
    }
}
