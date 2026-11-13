<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ReviewFraudFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:open,investigating,resolved,dismissed'],
            'review_notes' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
