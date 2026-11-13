<?php

namespace App\Http\Requests\Api;

class ReschedulingPolicyRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'policy_name' => [...$this->requiredOnCreate(), 'string', 'max:150'],
            'minimum_notice_hours' => [...$this->requiredOnCreate(), 'integer', 'min:0', 'max:8760'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
