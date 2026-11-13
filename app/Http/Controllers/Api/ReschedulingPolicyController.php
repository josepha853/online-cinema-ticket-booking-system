<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ReschedulingPolicyRequest;
use App\Models\ReschedulingPolicy;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReschedulingPolicyController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        return $this->listing(
            ReschedulingPolicy::query()->orderBy('policy_id'),
            $request,
            'Rescheduling policies retrieved.',
        );
    }

    public function show(ReschedulingPolicy $reschedulingPolicy): JsonResponse
    {
        return ApiResponse::success($reschedulingPolicy, 'Rescheduling policy retrieved.');
    }

    public function store(ReschedulingPolicyRequest $request): JsonResponse
    {
        $policy = DB::transaction(function () use ($request): ReschedulingPolicy {
            $data = $request->validated();
            $this->deactivateOtherPolicies($data['status'] ?? 'active');

            return ReschedulingPolicy::query()->create($data);
        });

        return $this->created($policy, 'Rescheduling policy created.');
    }

    public function update(
        ReschedulingPolicyRequest $request,
        ReschedulingPolicy $reschedulingPolicy,
    ): JsonResponse {
        DB::transaction(function () use ($request, $reschedulingPolicy): void {
            $data = $request->validated();
            $lockedPolicy = ReschedulingPolicy::query()
                ->whereKey($reschedulingPolicy->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            if (($data['status'] ?? $lockedPolicy->status) === 'active') {
                $this->deactivateOtherPolicies('active', $lockedPolicy->getKey());
            }
            $lockedPolicy->update($data);
        });

        return $this->updated($reschedulingPolicy, 'Rescheduling policy updated.');
    }

    public function destroy(ReschedulingPolicy $reschedulingPolicy): JsonResponse
    {
        $reschedulingPolicy->update(['status' => 'inactive']);

        return $this->deactivated($reschedulingPolicy, 'Rescheduling policy deactivated.');
    }

    private function deactivateOtherPolicies(string $status, int|string|null $exceptId = null): void
    {
        if ($status === 'active') {
            ReschedulingPolicy::query()
                ->where('status', 'active')
                ->when($exceptId, fn ($query) => $query->where('policy_id', '!=', $exceptId))
                ->lockForUpdate()
                ->update(['status' => 'inactive']);
        }
    }
}
