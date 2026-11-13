<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $table = 'bookings';

    protected $primaryKey = 'booking_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'booking_reference',
        'idempotency_key',
        'request_hash',
        'show_id',
        'subtotal',
        'promotion_id',
        'promotion_code',
        'promotion_discount',
        'loyalty_points_redeemed',
        'loyalty_discount',
        'booking_fee',
        'currency',
        'cancellation_policy_id',
        'cancellation_policy_name',
        'cancellation_minimum_notice_hours',
        'cancellation_fee_type',
        'cancellation_fee_value',
        'total_amount',
        'status',
        'expires_at',
        'created_at',
    ];

    protected $hidden = [
        'request_hash',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'promotion_discount' => 'decimal:2',
            'loyalty_discount' => 'decimal:2',
            'booking_fee' => 'decimal:2',
            'cancellation_fee_value' => 'decimal:2',
            'loyalty_points_redeemed' => 'integer',
            'cancellation_minimum_notice_hours' => 'integer',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function show(): BelongsTo
    {
        return $this->belongsTo(Show::class, 'show_id', 'show_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id', 'promotion_id');
    }

    public function cancellationPolicy(): BelongsTo
    {
        return $this->belongsTo(CancellationPolicy::class, 'cancellation_policy_id', 'policy_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingItem::class, 'booking_id', 'booking_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'booking_id', 'booking_id');
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'booking_id', 'booking_id');
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class, 'booking_id', 'booking_id');
    }

    public function promotionUsages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class, 'booking_id', 'booking_id');
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(Cancellation::class, 'booking_id', 'booking_id');
    }

    public function reschedulingRequests(): HasMany
    {
        return $this->hasMany(ReschedulingRequest::class, 'booking_id', 'booking_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'booking_id', 'booking_id');
    }

    public function fraudFlags(): HasMany
    {
        return $this->hasMany(FraudFlag::class, 'booking_id', 'booking_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class, 'booking_id', 'booking_id');
    }
}
