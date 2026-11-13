<?php

namespace App\Http\Requests\Api;

use App\Models\CancellationPolicy;
use Illuminate\Validation\Validator;

class CancellationPolicyRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'policy_name' => [...$this->requiredOnCreate(), 'string', 'max:150'],
            'minimum_notice_hours' => [...$this->requiredOnCreate(), 'integer', 'min:0', 'max:8760'],
            'fee_type' => [...$this->requiredOnCreate(), 'string', 'in:none,fixed,amount,percentage,percent'],
            'fee_value' => [...$this->requiredOnCreate(), 'numeric', 'min:0'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $policy = $this->route('cancellation_policy');
                $feeType = $this->input(
                    'fee_type',
                    $policy instanceof CancellationPolicy ? $policy->fee_type : null,
                );
                $feeValue = $this->input(
                    'fee_value',
                    $policy instanceof CancellationPolicy ? $policy->fee_value : 0,
                );
                if (
                    in_array($feeType, ['percentage', 'percent'], true)
                    && (float) $feeValue > 100
                ) {
                    $validator->errors()->add('fee_value', 'Percentage cancellation fees cannot exceed 100.');
                }
            },
        ];
    }
}
