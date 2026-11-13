<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\TheaterRequest;
use App\Models\Theater;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TheaterController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(Theater::query()->orderBy('theater_id'), $request, 'Theaters retrieved.');
    }

    public function show(Theater $theater): JsonResponse
    {
        return ApiResponse::success($theater, 'Theater retrieved.');
    }

    public function store(TheaterRequest $request): JsonResponse
    {
        return $this->created(Theater::create($request->validated()), 'Theater created.');
    }

    public function update(TheaterRequest $request, Theater $theater): JsonResponse
    {
        $theater->update($request->validated());

        return $this->updated($theater, 'Theater updated.');
    }

    public function destroy(Theater $theater): JsonResponse
    {
        return $this->deactivated($theater, 'Theater deactivated.');
    }
}
