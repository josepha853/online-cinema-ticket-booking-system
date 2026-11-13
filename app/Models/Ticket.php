<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $table = 'tickets';

    protected $primaryKey = 'ticket_id';

    public $timestamps = false;

    protected $fillable = [
        'booking_item_id',
        'ticket_code',
        'qr_token',
        'checked_in',
        'checked_in_at',
        'cancelled_at',
        'status',
    ];

    protected $hidden = [
        'qr_token',
    ];

    protected function casts(): array
    {
        return [
            'checked_in' => 'boolean',
            'checked_in_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function bookingItem(): BelongsTo
    {
        return $this->belongsTo(BookingItem::class, 'booking_item_id', 'booking_item_id');
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(TicketCheckin::class, 'ticket_id', 'ticket_id');
    }
}
