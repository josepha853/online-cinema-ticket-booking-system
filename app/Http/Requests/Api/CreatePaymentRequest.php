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
        $values = [
            'idempotency_key' => $this->header('Idempotency-Key'),
        ];
        $phone = $this->input('payer_phone');

        if (is_string($phone)) {
            $phone = preg_replace('/[\s()-]/', '', $phone) ?? $phone;

            if (preg_match('/^0(7\d{8})$/', $phone, $matches)) {
                $phone = '250'.$matches[1];
            } elseif (preg_match('/^\+?250(7\d{8})$/', $phone, $matches)) {
                $phone = '250'.$matches[1];
            }

            $values['payer_phone'] = $phone;
        }

        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128'],
            'method' => ['required', 'string', 'max:50'],
            'payer_phone' => [
                'required_if:method,mtn_momo,airtel_money',
                'prohibited_if:method,wallet,demo',
                'prohibited_unless:method,mtn_momo,airtel_money',
                'nullable',
                'string',
                'regex:/^2507[0-9]{8}$/',
            ],
            'amount' => ['prohibited'],
            'currency' => ['prohibited'],
            'payment_reference' => ['prohibited'],
        ];
    }
}
