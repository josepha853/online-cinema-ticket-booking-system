<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Feedback extends Model
{
    protected $table = 'feedback';

    protected $primaryKey = 'feedback_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'show_id',
        'rating',
        'comment',
        'status',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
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
}
