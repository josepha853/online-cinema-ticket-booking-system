<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckInTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'qr_payload' => ['nullable', 'string', 'max:128'],
            'ticket_code' => ['nullable', 'string', 'max:64'],
            'show_id' => ['required', 'integer', 'exists:shows,show_id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasQrPayload = is_string($this->input('qr_payload')) && $this->input('qr_payload') !== '';
            $hasTicketCode = is_string($this->input('ticket_code')) && $this->input('ticket_code') !== '';

            if ($hasQrPayload === $hasTicketCode) {
                $validator->errors()->add('qr_payload', 'Provide either qr_payload or ticket_code, but not both.');
            }
        });
    }
}
