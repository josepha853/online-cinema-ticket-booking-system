<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class FraudFlag extends Model
{
    protected $table = 'fraud_flags';

    protected $primaryKey = 'flag_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'booking_id',
        'flag_type',
        'description',
        'status',
        'reviewed_by',
        'review_notes',
        'reviewed_at',
        'fingerprint',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'user_id');
    }
}
