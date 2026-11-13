<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CreateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->header('Idempotency-Key'),
            'promotion_code' => is_string($this->input('promotion_code'))
                ? strtoupper(trim($this->input('promotion_code')))
                : $this->input('promotion_code'),
        ]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.seat_id' => ['required', 'integer', 'distinct', 'exists:seats,seat_id'],
            'items.*.ticket_type_id' => ['required', 'integer', 'exists:ticket_types,type_id'],
            'items.*.price' => ['prohibited'],
            'items.*.quantity' => ['prohibited'],
            'items.*.discount' => ['prohibited'],
            'promotion_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'loyalty_points' => ['sometimes', 'integer', 'min:0'],
            'price' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'promotion_discount' => ['prohibited'],
            'loyalty_discount' => ['prohibited'],
            'booking_fee' => ['prohibited'],
            'total_amount' => ['prohibited'],
        ];
    }
}
