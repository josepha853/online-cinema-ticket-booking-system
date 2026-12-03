<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Model;

class Auditorium extends Model
{
    protected $table = 'auditoriums';

    protected $primaryKey = 'aud_id';

    public $timestamps = false;

    protected $fillable = [
        'theater_id',
        'name',
        'capacity',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
        ];
    }

    public function theater(): BelongsTo
    {
        return $this->belongsTo(Theater::class, 'theater_id', 'theater_id');
    }

    public function seatingLayouts(): HasMany
    {
        return $this->hasMany(SeatingLayout::class, 'aud_id', 'aud_id');
    }

    public function activeLayout(): HasOne
    {
        return $this->hasOne(SeatingLayout::class, 'aud_id', 'aud_id')
            ->where('status', 'active')
            ->orderByDesc('version');
    }

    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class, 'aud_id', 'aud_id');
    }

    public function operationalSeats(): HasMany
    {
        return $this->seats()->where('status', '!=', 'inactive');
    }

    public function shows(): HasMany
    {
        return $this->hasMany(Show::class, 'aud_id', 'aud_id');
    }

    public function hasActiveShows(): bool
    {
        return $this->activeShows()->exists();
    }

    public function activeShows(): HasMany
    {
        $now = now();
        $today = $now->toDateString();
        $time = $now->format('H:i:s');
        $yesterday = $now->copy()->subDay()->toDateString();

        return $this->shows()
            ->where('status', 'scheduled')
            ->where(function ($query) use ($today, $time, $yesterday): void {
                $query->whereDate('show_date', '>', $today)
                    ->orWhere(fn ($query) => $query
                        ->whereDate('show_date', $today)
                        ->where(fn ($query) => $query
                            ->where('end_time', '>', $time)
                            ->orWhereColumn('end_time', '<=', 'start_time')))
                    ->orWhere(fn ($query) => $query
                        ->whereDate('show_date', $yesterday)
                        ->whereColumn('end_time', '<=', 'start_time')
                        ->where('end_time', '>', $time));
            });
    }
}
