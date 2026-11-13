<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ReschedulingRequest extends Model
{
    protected $table = 'rescheduling_requests';

    protected $primaryKey = 'rescheduling_request_id';

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'requested_by',
        'old_show_id',
        'new_show_id',
        'policy_id',
        'policy_name',
        'minimum_notice_hours',
        'idempotency_key',
        'request_hash',
        'old_items',
        'new_items',
        'price_difference',
        'reason',
        'status',
        'created_at',
        'processed_at',
    ];

    protected $hidden = [
        'request_hash',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'minimum_notice_hours' => 'integer',
            'old_items' => 'array',
            'new_items' => 'array',
            'price_difference' => 'decimal:2',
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

    public function oldShow(): BelongsTo
    {
        return $this->belongsTo(Show::class, 'old_show_id', 'show_id');
    }

    public function newShow(): BelongsTo
    {
        return $this->belongsTo(Show::class, 'new_show_id', 'show_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ReschedulingPolicy::class, 'policy_id', 'policy_id');
    }
}
