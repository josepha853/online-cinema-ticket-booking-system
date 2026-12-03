<?php

namespace App\Services;

use App\Models\Auditorium;
use App\Models\Seat;
use App\Models\SeatingLayout;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShowSeatInventory
{
    public function initialize(Show $show): void
    {
        if ($show->showSeats()->exists()) {
            return;
        }

        $auditorium = Auditorium::query()
            ->whereKey($show->aud_id)
            ->lockForUpdate()
            ->firstOrFail();
        $seats = Seat::query()
            ->where('aud_id', $auditorium->getKey())
            ->where('status', '!=', 'inactive')
            ->orderBy('row_label')
            ->orderBy('seat_number')
            ->get(['seat_id', 'row_label', 'seat_number', 'status']);

        $layout = SeatingLayout::query()
            ->where('aud_id', $auditorium->getKey())
            ->where('status', 'active')
            ->orderByDesc('version')
            ->first();

        if ($seats->count() !== $auditorium->capacity || ! $layout || ! $this->layoutMatchesSeats($layout, $seats)) {
            throw ValidationException::withMessages([
                'aud_id' => ['The auditorium must have an active layout and individual seats matching its capacity before scheduling a show.'],
            ]);
        }

        $rows = $seats->map(fn (Seat $seat): array => [
            'show_id' => $show->getKey(),
            'seat_id' => $seat->getKey(),
            'status' => in_array($seat->status, ['active', 'available'], true) ? 'available' : 'blocked',
            'hold_expires_at' => null,
            'held_by' => null,
        ]);

        foreach ($rows->chunk(500) as $chunk) {
            ShowSeat::query()->insertOrIgnore($chunk->all());
        }
    }

    /**
     * Add the new seat to existing show inventories without changing booked seats.
     *
     * @param iterable<Show> $shows
     */
    public function addSeatToShows(Seat $seat, iterable $shows): void
    {
        if ($seat->status === 'inactive') {
            return;
        }

        $status = in_array($seat->status, ['active', 'available'], true) ? 'available' : 'blocked';
        $rows = [];

        foreach ($shows as $show) {
            $rows[] = [
                'show_id' => $show->getKey(),
                'seat_id' => $seat->getKey(),
                'status' => $status,
                'hold_expires_at' => null,
                'held_by' => null,
            ];
        }

        if ($rows !== []) {
            ShowSeat::query()->insertOrIgnore($rows);
        }
    }

    public function hold(Show $show, User $user, array $seatIds): ?Collection
    {
        return DB::transaction(function () use ($show, $user, $seatIds): ?Collection {
            $lockedShow = Show::query()->whereKey($show->getKey())->lockForUpdate()->firstOrFail();

            if (! $lockedShow->isBookable()) {
                return null;
            }

            $showStartsAt = $lockedShow->show_date
                ->copy()
                ->setTimeFromTimeString($lockedShow->start_time);

            $this->initialize($lockedShow);
            $this->releaseExpired($lockedShow->getKey());

            $showSeats = ShowSeat::query()
                ->where('show_id', $lockedShow->getKey())
                ->whereIn('seat_id', $seatIds)
                ->with('seat')
                ->orderBy('seat_id')
                ->lockForUpdate()
                ->get();

            if ($showSeats->count() !== count($seatIds)) {
                throw ValidationException::withMessages([
                    'seat_ids' => ['One or more seats do not belong to this show.'],
                ]);
            }

            $now = now();
            foreach ($showSeats as $showSeat) {
                $isOwnedHold = $showSeat->status === 'held'
                    && (int) $showSeat->held_by === (int) $user->getKey();

                if ($showSeat->status !== 'available' && ! $isOwnedHold) {
                    return null;
                }

                if ($showSeat->seat->status !== 'available') {
                    return null;
                }
            }

            $expiresAt = $now->copy()->addMinutes(config('cinema.seat_hold_minutes', 10));
            if ($expiresAt->greaterThan($showStartsAt)) {
                $expiresAt = $showStartsAt;
            }

            foreach ($showSeats as $showSeat) {
                $showSeat->update([
                    'status' => 'held',
                    'hold_expires_at' => $expiresAt,
                    'held_by' => $user->getKey(),
                ]);
            }

            return $showSeats->load('seat');
        });
    }

    public function releaseForUser(Show $show, User $user): int
    {
        return DB::transaction(function () use ($show, $user): int {
            Show::query()->whereKey($show->getKey())->lockForUpdate()->firstOrFail();

            return ShowSeat::query()
                ->where('show_id', $show->getKey())
                ->where('status', 'held')
                ->where('held_by', $user->getKey())
                ->lockForUpdate()
                ->get()
                ->each(fn (ShowSeat $showSeat) => $showSeat->update([
                    'status' => 'available',
                    'hold_expires_at' => null,
                    'held_by' => null,
                ]))
                ->count();
        });
    }

    public function releaseExpired(?int $showId = null): int
    {
        $query = ShowSeat::query()
            ->where('status', 'held')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now());

        if ($showId !== null) {
            $query->where('show_id', $showId);
        }

        return DB::transaction(fn (): int => $query->update([
            'status' => 'available',
            'hold_expires_at' => null,
            'held_by' => null,
        ]));
    }

    private function layoutMatchesSeats(SeatingLayout $layout, Collection $seats): bool
    {
        $positions = [];
        foreach ($layout->layout_data['rows'] ?? [] as $row) {
            if (! isset($row['label'], $row['seats']) || ! is_array($row['seats'])) {
                return false;
            }

            foreach ($row['seats'] as $number) {
                $key = $row['label'].':'.$number;
                if (isset($positions[$key])) {
                    return false;
                }
                $positions[$key] = true;
            }
        }

        if (count($positions) !== $seats->count()) {
            return false;
        }

        foreach ($seats as $seat) {
            if (! isset($positions[$seat->row_label.':'.$seat->seat_number])) {
                return false;
            }
        }

        return true;
    }
}
