<?php

namespace App\Http\Controllers\Api;

use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerLoyaltyController extends CatalogController
{
    public function show(Request $request): JsonResponse
    {
        $account = LoyaltyAccount::query()
            ->where('user_id', $request->user()->getKey())
            ->first();

        return ApiResponse::success([
            'points_balance' => $account?->points_balance ?? 0,
            'updated_at' => $account?->updated_at,
        ], 'Loyalty balance retrieved.');
    }

    public function transactions(Request $request): JsonResponse
    {
        $transactions = LoyaltyTransaction::query()
            ->where('user_id', $request->user()->getKey())
            ->with('booking:booking_id,booking_reference')
            ->orderByDesc('loyalty_transaction_id');

        return $this->listing($transactions, $request, 'Loyalty transactions retrieved.');
    }
}
