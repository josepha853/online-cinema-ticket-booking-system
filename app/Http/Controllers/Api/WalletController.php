<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\WalletTopUpRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\CheckoutPricing;
use App\Support\ApiResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends CatalogController
{
    public function topUp(WalletTopUpRequest $request, CheckoutPricing $pricing): JsonResponse
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new HttpResponseException(ApiResponse::error(
                'Simulated wallet top-ups are available only in local and testing environments.',
                403,
            ));
        }

        $userId = (int) $request->user()->getKey();
        $amountCents = $pricing->toMinorUnits((string) $request->validated('amount'));
        $reference = 'wallet-topup:'.hash('sha256', $request->validated('idempotency_key'));
        $result = DB::transaction(function () use ($userId, $amountCents, $pricing, $reference) {
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            $wallet = Wallet::query()->where('user_id', $userId)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = Wallet::query()->create([
                    'user_id' => $userId,
                    'balance' => '0.00',
                    'updated_at' => now(),
                ]);
            }

            $existing = WalletTransaction::query()
                ->where('wallet_id', $wallet->getKey())
                ->where('reference', $reference)
                ->first();

            if ($existing) {
                if ($pricing->toMinorUnits($existing->amount) !== $amountCents) {
                    return ['conflict' => true];
                }

                return ['transaction' => $existing, 'wallet' => $wallet, 'created' => false];
            }

            $balanceCents = $pricing->toMinorUnits($wallet->balance) + $amountCents;
            $wallet->forceFill([
                'balance' => $pricing->fromMinorUnits($balanceCents),
                'updated_at' => now(),
            ])->save();

            $transaction = $wallet->transactions()->create([
                'transaction_type' => 'top_up',
                'amount' => $pricing->fromMinorUnits($amountCents),
                'reference' => $reference,
                'status' => 'completed',
                'created_at' => now(),
            ]);

            AuditLog::query()->create([
                'user_id' => $userId,
                'action' => 'wallet.top_up',
                'target_table' => 'wallets',
                'target_id' => (string) $wallet->getKey(),
                'details' => [
                    'amount' => $pricing->fromMinorUnits($amountCents),
                    'currency' => config('cinema.checkout.currency'),
                    'simulated' => true,
                ],
                'created_at' => now(),
            ]);

            return ['transaction' => $transaction, 'wallet' => $wallet, 'created' => true];
        });

        if ($result['conflict'] ?? false) {
            return ApiResponse::error('This idempotency key was already used with a different amount.', 409);
        }

        return ApiResponse::success([
            'transaction' => $result['transaction'],
            'balance' => $result['wallet']->fresh()->balance,
            'currency' => config('cinema.checkout.currency'),
            'simulated' => true,
        ], $result['created'] ? 'Simulated wallet top-up completed.' : 'Wallet top-up was already completed.', $result['created'] ? 201 : 200);
    }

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
