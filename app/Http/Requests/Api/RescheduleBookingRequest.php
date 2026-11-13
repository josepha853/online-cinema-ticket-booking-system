<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleBookingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->header('Idempotency-Key'),
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128'],
            'show_id' => ['required', 'integer', 'exists:shows,show_id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.seat_id' => ['required', 'integer', 'distinct', 'exists:seats,seat_id'],
            'items.*.ticket_type_id' => ['required', 'integer', 'exists:ticket_types,type_id'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'price' => ['prohibited'],
            'price_difference' => ['prohibited'],
            'total_amount' => ['prohibited'],
        ];
    }
}
