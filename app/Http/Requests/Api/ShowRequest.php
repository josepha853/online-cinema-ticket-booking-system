<?php

namespace App\Http\Requests\Api;

class ShowRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'movie_id' => [...$this->requiredOnCreate(), 'integer', 'exists:movies,movie_id'],
            'aud_id' => [...$this->requiredOnCreate(), 'integer', 'exists:auditoriums,aud_id'],
            'show_type' => [...$this->requiredOnCreate(), 'string', 'max:50'],
            'show_date' => [...$this->requiredOnCreate(), 'date_format:Y-m-d'],
            'start_time' => [...$this->requiredOnCreate(), 'date_format:H:i:s'],
            'end_time' => ['sometimes', 'date_format:H:i:s'],
            'language' => [...$this->requiredOnCreate(), 'string', 'max:100'],
            'status' => ['sometimes', 'string', 'in:scheduled,cancelled,completed'],
        ];
    }
}
