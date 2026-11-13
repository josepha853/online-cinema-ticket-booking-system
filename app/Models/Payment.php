<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $table = 'payments';

    protected $primaryKey = 'payment_id';

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'payment_reference',
        'idempotency_key',
        'request_hash',
        'method',
        'payer_phone',
        'amount',
        'currency',
        'status',
        'paid_at',
        'failed_at',
    ];

    protected $hidden = [
        'request_hash',
        'payer_phone',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payer_phone' => 'encrypted',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'payment_id', 'payment_id');
    }
}
