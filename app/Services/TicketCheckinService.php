<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Payment;
use App\Models\Show;
use App\Models\ShowSeat;
use App\Models\Ticket;
use App\Models\TicketCheckin;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketCheckinService
{
    public function __construct(private readonly CheckoutPricing $pricing) {}

    /**
     * @return array{ticket: Ticket, checkin: TicketCheckin}
     */
    public function checkIn(string $credential, string $credentialType, int|string $showId, User $staff): array
    {
        $ticketId = null;
        try {
            $ticketQuery = match ($credentialType) {
                'qr_payload' => $this->ticketQueryFromQrPayload($credential),
                'ticket_code' => $this->ticketQueryFromCode($credential),
                default => throw new BookingConflictException('The scanned ticket credential is invalid.'),
            };
            $ticketSnapshot = $ticketQuery->first();
            if (! $ticketSnapshot) {
                throw new BookingConflictException('The scanned ticket credential is invalid.');
            }
            $ticketId = $ticketSnapshot->getKey();

            $itemSnapshot = BookingItem::query()->find($ticketSnapshot->booking_item_id);
            $bookingSnapshot = $itemSnapshot ? Booking::query()->find($itemSnapshot->booking_id) : null;
            if (! $itemSnapshot || ! $bookingSnapshot) {
                throw new BookingConflictException('The scanned ticket is invalid.');
            }

            return DB::transaction(function () use (
                $credential,
                $credentialType,
                $ticketSnapshot,
                $bookingSnapshot,
                $itemSnapshot,
                $showId,
                $staff,
            ): array {
                $userIds = collect([$bookingSnapshot->user_id, $staff->getKey()])->unique()->sort()->values();
                $users = User::query()
                    ->whereIn('user_id', $userIds)
                    ->orderBy('user_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('user_id');
                $lockedStaff = $users->get($staff->getKey());
                if (
                    ! $lockedStaff
                    || $lockedStaff->status !== User::STATUS_ACTIVE
                    || ! in_array($lockedStaff->role, [User::ROLE_STAFF, User::ROLE_CINEMA_MANAGER, User::ROLE_ADMIN], true)
                ) {
                    throw new BookingConflictException('Only active cinema staff can check in tickets.');
                }

                $show = Show::query()
                    ->whereKey($bookingSnapshot->show_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $booking = Booking::query()
                    ->whereKey($bookingSnapshot->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                if (
                    (string) $booking->show_id !== (string) $showId
                    || (string) $booking->show_id !== (string) $show->getKey()
                ) {
                    throw new BookingConflictException('This ticket is not assigned to the selected show.');
                }

                $item = BookingItem::query()
                    ->whereKey($itemSnapshot->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $ticket = Ticket::query()->whereKey($ticketSnapshot->getKey())->lockForUpdate()->firstOrFail();
                $showSeat = ShowSeat::query()
                    ->whereKey($item->show_seat_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $credentialIsValid = $credentialType === 'qr_payload'
                    ? hash_equals((string) $ticket->qr_token, substr($credential, strlen('cinema-ticket:v1:')))
                    : hash_equals((string) $ticket->ticket_code, $credential);
                if (! $credentialIsValid) {
                    throw new BookingConflictException('The scanned ticket credential is invalid.');
                }
                if ($ticket->checked_in || $ticket->checkins()->exists()) {
                    throw new BookingConflictException('This ticket has already been checked in.');
                }
                if (
                    $ticket->status !== 'valid'
                    || $ticket->cancelled_at
                    || $item->status !== 'confirmed'
                    || $booking->status !== 'confirmed'
                ) {
                    throw new BookingConflictException('This ticket or booking is cancelled or invalid.');
                }
                if ($show->status !== 'scheduled' || $show->endsAt()->lessThanOrEqualTo(now())) {
                    throw new BookingConflictException('This ticket has expired or its show is unavailable.');
                }
                if (
                    (string) $showSeat->show_id !== (string) $show->getKey()
                    || $showSeat->status !== 'booked'
                ) {
                    throw new BookingConflictException('The ticket seat assignment is invalid.');
                }

                $this->assertPaymentIsValid($booking);

                $checkedInAt = now();
                $ticket->update([
                    'checked_in' => true,
                    'checked_in_at' => $checkedInAt,
                ]);
                $checkin = TicketCheckin::query()->create([
                    'ticket_id' => $ticket->getKey(),
                    'staff_id' => $lockedStaff->getKey(),
                    'checked_in_at' => $checkedInAt,
                    'result' => 'accepted',
                ]);
                $this->recordAudit(
                    $lockedStaff,
                    $ticket->getKey(),
                    $showId,
                    $credentialType,
                    'accepted',
                    null,
                    $checkin->getKey(),
                );

                return [
                    'ticket' => $ticket->load('bookingItem.booking.show.movie', 'bookingItem.showSeat.seat'),
                    'checkin' => $checkin,
                ];
            }, 3);
        } catch (BookingConflictException $exception) {
            $this->recordAudit($staff, $ticketId, $showId, $credentialType, 'rejected', $exception->getMessage());

            throw $exception;
        }
    }

    private function ticketQueryFromQrPayload(string $credential): \Illuminate\Database\Eloquent\Builder
    {
        if (! preg_match('/^cinema-ticket:v1:([A-Za-z0-9]{64})$/D', $credential, $matches)) {
            throw new BookingConflictException('The scanned ticket QR code is invalid.');
        }

        return Ticket::query()->where('qr_token', $matches[1]);
    }

    private function ticketQueryFromCode(string $credential): \Illuminate\Database\Eloquent\Builder
    {
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $credential)) {
            throw new BookingConflictException('The entered ticket code is invalid.');
        }

        return Ticket::query()->where('ticket_code', $credential);
    }

    private function recordAudit(
        User $staff,
        int|string|null $ticketId,
        int|string $showId,
        string $credentialType,
        string $result,
        ?string $reason,
        int|string|null $checkinId = null,
    ): void {
        AuditLog::query()->create([
            'user_id' => $staff->getKey(),
            'action' => 'ticket.checkin_'.$result,
            'target_table' => 'tickets',
            'target_id' => $ticketId === null ? null : (string) $ticketId,
            'details' => array_filter([
                'show_id' => (string) $showId,
                'result' => $result,
                'credential_type' => $credentialType,
                'reason' => $reason,
                'checkin_id' => $checkinId === null ? null : (string) $checkinId,
            ], static fn (mixed $value): bool => $value !== null),
            'created_at' => now(),
        ]);
    }

    private function assertPaymentIsValid(Booking $booking): void
    {
        $bookingTotal = $this->pricing->toMinorUnits($booking->total_amount);
        $paidPayments = Payment::query()
            ->where('booking_id', $booking->getKey())
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->orderBy('payment_id')
            ->lockForUpdate()
            ->get();

        if ($bookingTotal === 0 && $paidPayments->isEmpty()) {
            return;
        }

        if (
            $paidPayments->count() !== 1
            || $this->pricing->toMinorUnits($paidPayments->first()->amount) !== $bookingTotal
            || (
                $paidPayments->first()->currency !== null
                && $paidPayments->first()->currency !== $booking->currency
            )
        ) {
            throw new BookingConflictException('The booking payment is not valid for ticket verification.');
        }
    }
}
