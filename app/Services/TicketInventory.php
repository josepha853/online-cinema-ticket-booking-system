<?php

namespace App\Services;

use App\Models\Show;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketInventory
{
    public function reserve(TicketType $ticketType, int $quantity): TicketType
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => ['The reserved ticket quantity must be at least one.'],
            ]);
        }

        $showId = $ticketType->show_id;

        return DB::transaction(function () use ($showId, $ticketType, $quantity): TicketType {
            $show = Show::query()
                ->whereKey($showId)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedType = TicketType::query()
                ->whereKey($ticketType->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedType->show_id != $show->getKey() || ! $show->isBookable()) {
                throw ValidationException::withMessages([
                    'show_id' => ['This show is not accepting bookings.'],
                ]);
            }

            if ($lockedType->quantity_remaining < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ['There are not enough tickets remaining in this category.'],
                ]);
            }

            $lockedType->decrement('quantity_remaining', $quantity);

            return $lockedType->refresh();
        });
    }
}
