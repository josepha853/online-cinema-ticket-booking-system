<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends CatalogController
{
    public function show(Request $request): JsonResponse
    {
        $wallet = $request->user()->wallet()->first();

        return ApiResponse::success([
            'balance' => $wallet?->balance ?? '0.00',
            'currency' => config('cinema.checkout.currency'),
            'updated_at' => $wallet?->updated_at,
        ], 'Wallet balance retrieved.');
    }

    public function transactions(Request $request): JsonResponse
    {
        $transactions = WalletTransaction::query()
            ->whereHas('wallet', fn ($query) => $query->where('user_id', $request->user()->getKey()))
            ->with('booking:booking_id,booking_reference')
            ->orderByDesc('transaction_id');

        return $this->listing($transactions, $request, 'Wallet transactions retrieved.');
    }
}
