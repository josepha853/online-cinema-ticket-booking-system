<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Model;

class BookingItem extends Model
{
    protected $table = 'booking_items';

    protected $primaryKey = 'booking_item_id';

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'ticket_type_id',
        'show_seat_id',
        'price',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class, 'ticket_type_id', 'type_id');
    }

    public function showSeat(): BelongsTo
    {
        return $this->belongsTo(ShowSeat::class, 'show_seat_id', 'show_seat_id');
    }

    public function ticket(): HasOne
    {
        return $this->hasOne(Ticket::class, 'booking_item_id', 'booking_item_id');
    }
}
