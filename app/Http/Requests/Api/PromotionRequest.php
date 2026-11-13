<?php

namespace App\Http\Requests\Api;

use App\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PromotionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge(['code' => strtoupper(trim($code))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $promotion = $this->route('promotion');
        $creating = $this->isMethod('POST');

        return [
            'code' => [
                ...($creating ? ['required'] : ['sometimes', 'required']),
                'string',
                'max:64',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('promotions', 'code')
                    ->ignore($promotion instanceof Promotion ? $promotion->getKey() : null, 'promotion_id'),
            ],
            'discount_type' => [
                ...($creating ? ['required'] : ['sometimes', 'required']),
                'string',
                'in:percentage,percent,fixed,amount',
            ],
            'discount_value' => [...($creating ? ['required'] : ['sometimes', 'required']), 'numeric', 'min:0'],
            'start_date' => [...($creating ? ['required'] : ['sometimes', 'required']), 'date_format:Y-m-d'],
            'expiry_date' => [...($creating ? ['required'] : ['sometimes', 'required']), 'date_format:Y-m-d'],
            'usage_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $promotion = $this->route('promotion');
                $startDate = $this->input(
                    'start_date',
                    $promotion instanceof Promotion ? $promotion->start_date?->toDateString() : null,
                );
                $expiryDate = $this->input(
                    'expiry_date',
                    $promotion instanceof Promotion ? $promotion->expiry_date?->toDateString() : null,
                );
                if (is_string($startDate) && is_string($expiryDate) && $expiryDate < $startDate) {
                    $validator->errors()->add('expiry_date', 'The expiry date must be on or after the start date.');
                }

                $discountType = $this->input(
                    'discount_type',
                    $promotion instanceof Promotion ? $promotion->discount_type : null,
                );
                $discountValue = $this->input(
                    'discount_value',
                    $promotion instanceof Promotion ? $promotion->discount_value : null,
                );
                if (
                    in_array($discountType, ['percentage', 'percent'], true)
                    && $discountValue !== null
                    && (float) $discountValue > 100
                ) {
                    $validator->errors()->add('discount_value', 'Percentage discounts cannot exceed 100.');
                }
            },
        ];
    }
}
