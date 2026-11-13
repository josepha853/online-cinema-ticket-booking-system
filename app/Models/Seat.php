<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Seat extends Model
{
    protected $table = 'seats';

    protected $primaryKey = 'seat_id';

    public $timestamps = false;

    protected $fillable = [
        'aud_id',
        'row_label',
        'seat_number',
        'seat_type',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'seat_number' => 'integer',
        ];
    }

    public function auditorium(): BelongsTo
    {
        return $this->belongsTo(Auditorium::class, 'aud_id', 'aud_id');
    }

    public function showSeats(): HasMany
    {
        return $this->hasMany(ShowSeat::class, 'seat_id', 'seat_id');
    }
}
