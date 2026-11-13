<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class SeatingLayout extends Model
{
    protected $table = 'seating_layouts';

    protected $primaryKey = 'layout_id';

    public $timestamps = false;

    protected $fillable = [
        'aud_id',
        'layout_name',
        'layout_data',
        'version',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'layout_data' => 'array',
            'version' => 'integer',
        ];
    }

    public function auditorium(): BelongsTo
    {
        return $this->belongsTo(Auditorium::class, 'aud_id', 'aud_id');
    }
}
