<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

final class PasswordPolicy
{
    public static function rule(): Password
    {
        return Password::min(8)
            ->numbers()
            ->symbols()
            ->rules([
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && preg_match('/\p{Lu}/u', $value) !== 1) {
                        $fail('The password must contain at least one uppercase letter.');
                    }
                },
            ]);
    }

    public static function accepts(string $password): bool
    {
        return mb_strlen($password) >= 8
            && preg_match('/\p{Lu}/u', $password) === 1
            && preg_match('/\d/u', $password) === 1
            && preg_match('/\p{Z}|\p{S}|\p{P}/u', $password) === 1;
    }
}
