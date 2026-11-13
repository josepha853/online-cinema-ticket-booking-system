<?php

namespace App\Http\Requests\Api;

use App\Models\Auditorium;
use Illuminate\Validation\Rule;

class AuditoriumRequest extends CatalogRequest
{
    public function rules(): array
    {
        $auditorium = $this->route('auditorium');
        $theaterId = $this->input('theater_id', $auditorium instanceof Auditorium ? $auditorium->theater_id : null);

        return [
            'theater_id' => [...$this->requiredOnCreate(), 'integer', 'exists:theaters,theater_id'],
            'name' => [
                ...$this->requiredOnCreate(),
                'string',
                'max:255',
                Rule::unique('auditoriums', 'name')
                    ->where(fn ($query) => $query->where('theater_id', $theaterId))
                    ->ignore($auditorium instanceof Auditorium ? $auditorium->getKey() : null, 'aud_id'),
            ],
            'capacity' => [...$this->requiredOnCreate(), 'integer', 'min:1'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
