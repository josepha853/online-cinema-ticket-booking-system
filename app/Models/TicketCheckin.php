<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class TicketCheckin extends Model
{
    protected $table = 'ticket_checkins';

    protected $primaryKey = 'checkin_id';

    public $timestamps = false;

    protected $fillable = [
        'ticket_id',
        'staff_id',
        'checked_in_at',
        'result',
    ];

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id', 'ticket_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id', 'user_id');
    }
}
