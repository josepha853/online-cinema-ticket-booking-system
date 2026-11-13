<?php

namespace App\Http\Requests\Api;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => strtolower(trim($email))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->route('user');
        $creating = $this->isMethod('POST');

        return [
            'name' => array_merge(
                $creating ? ['required'] : ['sometimes', 'required'],
                ['string', 'max:255']
            ),
            'email' => [
                ...($creating ? ['required'] : ['sometimes', 'required']),
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    ->ignore($user instanceof User ? $user->getKey() : null, 'user_id'),
            ],
            'password' => $creating
                ? ['required', 'string', 'min:12', 'confirmed']
                : ['sometimes', 'string', 'min:12', 'confirmed'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'status' => ['sometimes', 'string', 'in:active,inactive,suspended'],
        ];
    }
}
