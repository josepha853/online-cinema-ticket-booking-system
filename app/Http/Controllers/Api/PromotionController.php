<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\PromotionRequest;
use App\Models\AuditLog;
use App\Models\Promotion;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PromotionController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(
            Promotion::query()->orderByDesc('promotion_id'),
            $request,
            'Promotions retrieved.',
        );
    }

    public function show(Promotion $promotion): JsonResponse
    {
        return ApiResponse::success($promotion, 'Promotion retrieved.');
    }

    public function store(PromotionRequest $request): JsonResponse
    {
        $promotion = DB::transaction(function () use ($request): Promotion {
            $promotion = Promotion::query()->create($request->validated());
            $this->recordAudit($request, 'promotion.created', $promotion);

            return $promotion;
        });

        return ApiResponse::success($promotion->refresh(), 'Promotion created.', 201);
    }

    public function update(PromotionRequest $request, Promotion $promotion): JsonResponse
    {
        $updated = DB::transaction(function () use ($request, $promotion): Promotion {
            $lockedPromotion = Promotion::query()
                ->whereKey($promotion->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedPromotion->update($request->validated());
            $this->recordAudit($request, 'promotion.updated', $lockedPromotion);

            return $lockedPromotion->refresh();
        }, 3);

        return ApiResponse::success($updated, 'Promotion updated.');
    }

    public function destroy(Request $request, Promotion $promotion): JsonResponse
    {
        $deactivated = DB::transaction(function () use ($request, $promotion): Promotion {
            $lockedPromotion = Promotion::query()
                ->whereKey($promotion->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedPromotion->update(['status' => 'inactive']);
            $this->recordAudit($request, 'promotion.deactivated', $lockedPromotion);

            return $lockedPromotion->refresh();
        }, 3);

        return ApiResponse::success($deactivated, 'Promotion deactivated.');
    }

    private function recordAudit(Request $request, string $action, Promotion $promotion): void
    {
        AuditLog::query()->create([
            'user_id' => $request->user()->getKey(),
            'action' => $action,
            'target_table' => 'promotions',
            'target_id' => (string) $promotion->getKey(),
            'details' => [
                'code' => $promotion->code,
                'status' => $promotion->status,
                'discount_type' => $promotion->discount_type,
            ],
            'created_at' => now(),
        ]);
    }
}
