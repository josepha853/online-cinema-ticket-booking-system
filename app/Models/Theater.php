<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Theater extends Model
{
    protected $table = 'theaters';

    protected $primaryKey = 'theater_id';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'address',
        'contact',
        'city',
        'status',
    ];

    public function auditoriums(): HasMany
    {
        return $this->hasMany(Auditorium::class, 'theater_id', 'theater_id');
    }
}
