<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CancellationPolicy extends Model
{
    protected $table = 'cancellation_policies';

    protected $primaryKey = 'policy_id';

    public $timestamps = false;

    protected $fillable = [
        'policy_name',
        'minimum_notice_hours',
        'fee_type',
        'fee_value',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'minimum_notice_hours' => 'integer',
            'fee_value' => 'decimal:2',
        ];
    }
}
