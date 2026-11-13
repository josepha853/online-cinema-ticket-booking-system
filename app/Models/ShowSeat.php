<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class ShowSeat extends Model
{
    protected $table = 'show_seats';

    protected $primaryKey = 'show_seat_id';

    public $timestamps = false;

    protected $fillable = [
        'show_id',
        'seat_id',
        'status',
        'hold_expires_at',
        'held_by',
    ];

    protected $hidden = [
        'held_by',
    ];

    protected function casts(): array
    {
        return [
            'hold_expires_at' => 'datetime',
        ];
    }

    public function show(): BelongsTo
    {
        return $this->belongsTo(Show::class, 'show_id', 'show_id');
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class, 'seat_id', 'seat_id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by', 'user_id');
    }

    public function bookingItems(): HasMany
    {
        return $this->hasMany(BookingItem::class, 'show_seat_id', 'show_seat_id');
    }
}
