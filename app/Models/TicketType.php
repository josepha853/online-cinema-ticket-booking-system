<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class TicketType extends Model
{
    protected $table = 'ticket_types';

    protected $primaryKey = 'type_id';

    public $timestamps = false;

    protected $fillable = [
        'show_id',
        'name',
        'price',
        'quantity_total',
        'quantity_remaining',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'quantity_total' => 'integer',
            'quantity_remaining' => 'integer',
        ];
    }

    public function show(): BelongsTo
    {
        return $this->belongsTo(Show::class, 'show_id', 'show_id');
    }

    public function bookingItems(): HasMany
    {
        return $this->hasMany(BookingItem::class, 'ticket_type_id', 'type_id');
    }
}
