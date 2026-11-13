<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\MovieRequest;
use App\Models\Movie;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MovieController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(Movie::query()->orderBy('movie_id'), $request, 'Movies retrieved.');
    }

    public function show(Movie $movie): JsonResponse
    {
        return ApiResponse::success($movie, 'Movie retrieved.');
    }

    public function store(MovieRequest $request): JsonResponse
    {
        $data = $request->validated();
        if ($request->hasFile('poster')) {
            $data['poster_path'] = $request->file('poster')->store('movie-posters', 'public');
            if (! $data['poster_path']) {
                throw new RuntimeException('The movie poster could not be stored.');
            }
        }
        unset($data['poster']);

        return $this->created(Movie::create($data), 'Movie created.');
    }

    public function update(MovieRequest $request, Movie $movie): JsonResponse
    {
        $data = $request->validated();
        $oldPosterPath = $movie->poster_path;
        if ($request->hasFile('poster')) {
            $data['poster_path'] = $request->file('poster')->store('movie-posters', 'public');
            if (! $data['poster_path']) {
                throw new RuntimeException('The movie poster could not be stored.');
            }
        }
        unset($data['poster']);
        $movie->update($data);

        if ($request->hasFile('poster') && is_string($oldPosterPath) && str_starts_with($oldPosterPath, 'movie-posters/')) {
            Storage::disk('public')->delete($oldPosterPath);
        }

        return $this->updated($movie, 'Movie updated.');
    }

    public function destroy(Movie $movie): JsonResponse
    {
        return $this->deactivated($movie, 'Movie deactivated.');
    }
}
