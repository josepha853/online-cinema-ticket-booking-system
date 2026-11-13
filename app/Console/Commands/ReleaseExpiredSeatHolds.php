<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use App\Services\ShowSeatInventory;
use Illuminate\Console\Command;

class ReleaseExpiredSeatHolds extends Command
{
    protected $signature = 'cinema:release-expired-seat-holds';

    protected $description = 'Release expired temporary seat holds';

    public function handle(ShowSeatInventory $inventory, BookingService $bookings): int
    {
        $expiredBookings = $bookings->expirePendingBookings();
        $released = $inventory->releaseExpired();
        $this->info("Expired {$expiredBookings} pending booking(s) and released {$released} expired seat hold(s).");

        return self::SUCCESS;
    }
}
