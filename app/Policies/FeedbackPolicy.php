<?php

namespace App\Policies;

use App\Models\Feedback;
use App\Models\User;

class FeedbackPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active'
            && in_array($user->role, [User::ROLE_ADMIN, User::ROLE_STAFF], true);
    }

    public function view(User $user, Feedback $feedback): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        return in_array($user->role, [User::ROLE_ADMIN, User::ROLE_STAFF], true)
            || (string) $feedback->user_id === (string) $user->getKey();
    }

    public function update(User $user, Feedback $feedback): bool
    {
        return $user->status === 'active'
            && in_array($user->role, [User::ROLE_ADMIN, User::ROLE_STAFF], true);
    }

    public function delete(User $user, Feedback $feedback): bool
    {
        return $user->status === 'active' && $user->role === User::ROLE_ADMIN;
    }
}
