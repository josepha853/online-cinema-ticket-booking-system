<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReschedulingPolicy extends Model
{
    protected $table = 'rescheduling_policies';

    protected $primaryKey = 'policy_id';

    public $timestamps = false;

    protected $fillable = [
        'policy_name',
        'minimum_notice_hours',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'minimum_notice_hours' => 'integer',
        ];
    }
}
