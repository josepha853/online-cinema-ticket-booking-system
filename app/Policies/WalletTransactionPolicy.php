<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WalletTransaction;

class WalletTransactionPolicy
{
    public function view(User $user, WalletTransaction $transaction): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        return $user->role === User::ROLE_ADMIN
            || (string) $transaction->wallet?->user_id === (string) $user->getKey();
    }
}
