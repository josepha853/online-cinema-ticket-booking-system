<?php

namespace App\Http\Requests\Api;

class MovieRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'title' => [...$this->requiredOnCreate(), 'string', 'max:255'],
            'description' => [...$this->nullableOnUpdate(), 'string'],
            'genre' => [...$this->nullableOnUpdate(), 'string'],
            'cast' => [...$this->nullableOnUpdate(), 'string'],
            'language' => [...$this->requiredOnCreate(), 'string', 'max:100'],
            'duration' => [...$this->requiredOnCreate(), 'integer', 'min:1'],
            'rating' => [...$this->nullableOnUpdate(), 'string', 'max:20'],
            'poster_path' => [...$this->nullableOnUpdate(), 'string', 'max:2048'],
            'poster' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'trailer_url' => [...$this->nullableOnUpdate(), 'url', 'max:2048'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
