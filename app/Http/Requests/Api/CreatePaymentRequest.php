<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128'],
            'method' => ['required', 'string', 'in:wallet,card,cash'],
            'payer_phone' => ['prohibited'],
            'amount' => ['prohibited'],
            'currency' => ['prohibited'],
            'payment_reference' => ['prohibited'],
            'cardholder_name' => ['prohibited'],
            'card_number' => ['prohibited'],
            'expiry' => ['prohibited'],
            'cvv' => ['prohibited'],
        ];
    }
}
