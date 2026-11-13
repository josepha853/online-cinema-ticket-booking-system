<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        if ($user->role === User::ROLE_ADMIN) {
            return true;
        }

        return (string) $ticket->bookingItem?->booking?->user_id === (string) $user->getKey();
    }
}
