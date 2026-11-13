<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Cancellation extends Model
{
    protected $table = 'cancellations';

    protected $primaryKey = 'cancellation_id';

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'requested_by',
        'reason',
        'fee_amount',
        'refund_amount',
        'status',
        'created_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'fee_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'created_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'user_id');
    }
}
