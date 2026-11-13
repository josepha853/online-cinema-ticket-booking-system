<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

abstract class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function requiredOnCreate(): array
    {
        return $this->isMethod('POST') ? ['required'] : ['sometimes', 'required'];
    }

    protected function nullableOnUpdate(): array
    {
        return $this->isMethod('POST') ? ['nullable'] : ['sometimes', 'nullable'];
    }
}
