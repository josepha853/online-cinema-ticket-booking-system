<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ReviewFraudFlagRequest;
use App\Models\AuditLog;
use App\Models\FraudFlag;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FraudFlagController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:open,investigating,resolved,dismissed'],
            'flag_type' => ['sometimes', 'string', 'max:100'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = FraudFlag::query()
            ->with('user:user_id,name,email', 'booking:booking_id,booking_reference')
            ->orderByDesc('created_at')
            ->orderByDesc('flag_id');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['flag_type'])) {
            $query->where('flag_type', $filters['flag_type']);
        }
        if (isset($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return ApiResponse::paginated(
            $query->paginate($filters['per_page'] ?? 20),
            'Fraud signals retrieved.',
        );
    }

    public function update(ReviewFraudFlagRequest $request, FraudFlag $fraudFlag): JsonResponse
    {
        $reviewed = DB::transaction(function () use ($request, $fraudFlag): FraudFlag {
            $flag = FraudFlag::query()->whereKey($fraudFlag->getKey())->lockForUpdate()->firstOrFail();
            $data = $request->validated();
            $flag->update([
                'status' => $data['status'],
                'review_notes' => $data['review_notes'],
                'reviewed_by' => $request->user()->getKey(),
                'reviewed_at' => now(),
            ]);

            AuditLog::query()->create([
                'user_id' => $request->user()->getKey(),
                'action' => 'fraud.flag_reviewed',
                'target_table' => 'fraud_flags',
                'target_id' => (string) $flag->getKey(),
                'details' => [
                    'flag_type' => $flag->flag_type,
                    'status' => $flag->status,
                ],
                'created_at' => now(),
            ]);

            return $flag->refresh()->load('user:user_id,name,email', 'reviewer:user_id,name,email');
        }, 3);

        return ApiResponse::success($reviewed, 'Fraud signal review saved.');
    }
}
