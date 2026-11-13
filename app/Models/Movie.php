<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Movie extends Model
{
    protected $table = 'movies';

    protected $primaryKey = 'movie_id';

    public $timestamps = false;

    protected $fillable = [
        'title',
        'description',
        'genre',
        'cast',
        'language',
        'duration',
        'rating',
        'poster_path',
        'trailer_url',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'duration' => 'integer',
        ];
    }

    public function shows(): HasMany
    {
        return $this->hasMany(Show::class, 'movie_id', 'movie_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(FavoriteMovie::class, 'movie_id', 'movie_id');
    }
}
