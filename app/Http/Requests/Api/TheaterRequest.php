<?php

namespace App\Http\Requests\Api;

class TheaterRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'name' => [...$this->requiredOnCreate(), 'string', 'max:255'],
            'address' => [...$this->requiredOnCreate(), 'string', 'max:255'],
            'contact' => [...$this->nullableOnUpdate(), 'string', 'max:64'],
            'city' => [...$this->requiredOnCreate(), 'string', 'max:100'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
