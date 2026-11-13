<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->status === 'active'
            && in_array($user->role, [User::ROLE_CUSTOMER, User::ROLE_ADMIN], true);
    }

    public function view(User $user, Booking $booking): bool
    {
        return $user->status === 'active'
            && ($user->role === User::ROLE_ADMIN || (string) $booking->user_id === (string) $user->getKey());
    }

    public function update(User $user, Booking $booking): bool
    {
        return $user->status === 'active' && $user->role === User::ROLE_ADMIN;
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->status === 'active'
            && ($user->role === User::ROLE_ADMIN || (string) $booking->user_id === (string) $user->getKey());
    }

    public function pay(User $user, Booking $booking): bool
    {
        return $user->status === 'active'
            && $user->role === User::ROLE_CUSTOMER
            && (string) $booking->user_id === (string) $user->getKey()
            && $booking->status === 'pending';
    }
}
