<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'city' => ['sometimes', 'string', 'max:120'],
            'theater_id' => ['sometimes', 'integer', 'exists:theaters,theater_id'],
            'auditorium_id' => ['sometimes', 'integer', 'exists:auditoriums,aud_id'],
            'show_id' => ['sometimes', 'integer', 'exists:shows,show_id'],
            'ticket_type_id' => ['sometimes', 'integer', 'exists:ticket_types,type_id'],
            'booking_status' => ['sometimes', 'string', 'in:pending,confirmed,cancelled,expired'],
            'payment_status' => ['sometimes', 'string', 'in:pending,paid,failed,cancelled'],
            'refund_status' => ['sometimes', 'string', 'in:pending,approved,processed,failed,cancelled'],
            'flag_status' => ['sometimes', 'string', 'in:open,investigating,resolved,dismissed'],
            'action' => ['sometimes', 'string', 'max:100'],
            'actor_id' => ['sometimes', 'integer', 'exists:users,user_id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $from = $this->input('from');
                $to = $this->input('to');

                if (
                    $validator->errors()->isEmpty()
                    && is_string($from)
                    && is_string($to)
                    && $to < $from
                ) {
                    $validator->errors()->add('to', 'The to date must be on or after the from date.');
                }
            },
        ];
    }
}
