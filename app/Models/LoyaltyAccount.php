<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class LoyaltyAccount extends Model
{
    protected $table = 'loyalty_accounts';

    protected $primaryKey = 'loyalty_account_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'points_balance',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'points_balance' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
