<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;

abstract class CatalogController extends Controller
{
    protected function listing(Builder $query, Request $request, string $message): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return ApiResponse::paginated(
            $query->paginate($data['per_page'] ?? 20),
            $message
        );
    }

    protected function created(Model $model, string $message): JsonResponse
    {
        return ApiResponse::success($model->refresh(), $message, 201);
    }

    protected function updated(Model $model, string $message): JsonResponse
    {
        return ApiResponse::success($model->refresh(), $message);
    }

    protected function deactivated(Model $model, string $message): JsonResponse
    {
        $model->update(['status' => 'inactive']);

        return ApiResponse::success($model->refresh(), $message);
    }
}
