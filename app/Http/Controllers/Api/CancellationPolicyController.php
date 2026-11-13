<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\CancellationPolicyRequest;
use App\Models\CancellationPolicy;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CancellationPolicyController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(
            CancellationPolicy::query()->orderBy('policy_id'),
            $request,
            'Cancellation policies retrieved.',
        );
    }

    public function show(CancellationPolicy $cancellationPolicy): JsonResponse
    {
        return ApiResponse::success($cancellationPolicy, 'Cancellation policy retrieved.');
    }

    public function store(CancellationPolicyRequest $request): JsonResponse
    {
        $policy = DB::transaction(function () use ($request): CancellationPolicy {
            $data = $request->validated();
            $this->deactivateOtherPolicies($data['status'] ?? 'active');

            return CancellationPolicy::query()->create($data);
        });

        return $this->created($policy, 'Cancellation policy created.');
    }

    public function update(
        CancellationPolicyRequest $request,
        CancellationPolicy $cancellationPolicy,
    ): JsonResponse {
        DB::transaction(function () use ($request, $cancellationPolicy): void {
            $data = $request->validated();
            $lockedPolicy = CancellationPolicy::query()
                ->whereKey($cancellationPolicy->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            if (($data['status'] ?? $lockedPolicy->status) === 'active') {
                $this->deactivateOtherPolicies('active', $lockedPolicy->getKey());
            }
            $lockedPolicy->update($data);
        });

        return $this->updated($cancellationPolicy, 'Cancellation policy updated.');
    }

    public function destroy(CancellationPolicy $cancellationPolicy): JsonResponse
    {
        $cancellationPolicy->update(['status' => 'inactive']);

        return $this->deactivated($cancellationPolicy, 'Cancellation policy deactivated.');
    }

    private function deactivateOtherPolicies(string $status, int|string|null $exceptId = null): void
    {
        if ($status === 'active') {
            CancellationPolicy::query()
                ->where('status', 'active')
                ->when($exceptId, fn ($query) => $query->where('policy_id', '!=', $exceptId))
                ->lockForUpdate()
                ->update(['status' => 'inactive']);
        }
    }
}
