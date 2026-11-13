<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    protected $table = 'promotions';

    protected $primaryKey = 'promotion_id';

    public $timestamps = false;

    protected $fillable = [
        'code',
        'discount_type',
        'discount_value',
        'start_date',
        'expiry_date',
        'usage_limit',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'start_date' => 'date',
            'expiry_date' => 'date',
            'usage_limit' => 'integer',
        ];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class, 'promotion_id', 'promotion_id');
    }
}
