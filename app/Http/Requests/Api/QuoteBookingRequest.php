<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class QuoteBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'promotion_code' => is_string($this->input('promotion_code'))
                ? strtoupper(trim($this->input('promotion_code')))
                : $this->input('promotion_code'),
        ]);
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.seat_id' => ['required', 'integer', 'distinct', 'exists:seats,seat_id'],
            'items.*.ticket_type_id' => ['required', 'integer', 'exists:ticket_types,type_id'],
            'items.*.price' => ['prohibited'],
            'items.*.quantity' => ['prohibited'],
            'items.*.discount' => ['prohibited'],
            'promotion_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'loyalty_points' => ['sometimes', 'integer', 'min:0'],
            'subtotal' => ['prohibited'],
            'promotion_discount' => ['prohibited'],
            'loyalty_discount' => ['prohibited'],
            'booking_fee' => ['prohibited'],
            'total_amount' => ['prohibited'],
        ];
    }
}
