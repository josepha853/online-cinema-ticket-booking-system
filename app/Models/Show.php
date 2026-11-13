<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Show extends Model
{
    protected $table = 'shows';

    protected $primaryKey = 'show_id';

    public $timestamps = false;

    protected $fillable = [
        'movie_id',
        'aud_id',
        'show_type',
        'show_date',
        'start_time',
        'end_time',
        'language',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'show_date' => 'date',
        ];
    }

    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class, 'movie_id', 'movie_id');
    }

    public function auditorium(): BelongsTo
    {
        return $this->belongsTo(Auditorium::class, 'aud_id', 'aud_id');
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class, 'show_id', 'show_id');
    }

    public function showSeats(): HasMany
    {
        return $this->hasMany(ShowSeat::class, 'show_id', 'show_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'show_id', 'show_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class, 'show_id', 'show_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ShowStatusHistory::class, 'show_id', 'show_id');
    }

    public function endsAt(): Carbon
    {
        $startsAt = $this->show_date->copy()->setTimeFromTimeString($this->start_time);
        $endsAt = $this->show_date->copy()->setTimeFromTimeString($this->end_time);

        return $endsAt->lessThanOrEqualTo($startsAt) ? $endsAt->addDay() : $endsAt;
    }

    public function isBookable(): bool
    {
        $startsAt = $this->show_date->copy()->setTimeFromTimeString($this->start_time);

        return $this->status === 'scheduled'
            && $startsAt->isFuture()
            && $this->movie()->where('status', 'active')->exists()
            && $this->auditorium()
                ->where('status', 'active')
                ->whereHas('theater', fn ($query) => $query->where('status', 'active'))
                ->exists();
    }
}
