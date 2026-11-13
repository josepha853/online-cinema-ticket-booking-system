<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\Ticket;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class TicketQrService
{
    public function __construct(private readonly CheckoutPricing $pricing) {}

    public function payload(Ticket $ticket): string
    {
        $ticket->loadMissing('bookingItem.booking.payments', 'bookingItem.showSeat.show');
        $bookingItem = $ticket->bookingItem;
        $booking = $bookingItem?->booking;
        $showSeat = $bookingItem?->showSeat;
        $show = $showSeat?->show;

        if (
            $ticket->status !== 'valid'
            || $ticket->checked_in
            || $ticket->cancelled_at
            || $bookingItem?->status !== 'confirmed'
            || ! $booking
            || $booking->status !== 'confirmed'
            || ! $show
            || (string) $show->show_id !== (string) $booking->show_id
            || $showSeat->status !== 'booked'
            || $show->status !== 'scheduled'
            || $show->endsAt()->lessThanOrEqualTo(now())
        ) {
            throw new BookingConflictException('A valid ticket QR code is not available for this booking.');
        }

        $this->assertPaymentIsValid($booking);

        if (! preg_match('/^[A-Za-z0-9]{64}$/D', (string) $ticket->qr_token)) {
            throw new BookingConflictException('The ticket verification reference is invalid.');
        }

        return 'cinema-ticket:v1:'.$ticket->qr_token;
    }

    public function svg(Ticket $ticket): string
    {
        return (new QRCode(new QROptions(['outputBase64' => false])))->render($this->payload($ticket));
    }

    private function assertPaymentIsValid(Booking $booking): void
    {
        $bookingTotal = $this->pricing->toMinorUnits($booking->total_amount);
        $paidPayments = $booking->payments->filter(
            fn ($payment): bool => $payment->status === 'paid' && $payment->paid_at !== null,
        );
        if ($bookingTotal < 0) {
            throw new BookingConflictException('The booking total is invalid for ticket verification.');
        }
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
