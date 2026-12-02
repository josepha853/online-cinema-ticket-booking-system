<?php

namespace App\Services;

use App\Mail\EmailVerificationOtp;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailVerificationService
{
    public function createInactiveUser(array $attributes): User
    {
        unset($attributes['password_confirmation'], $attributes['status'], $attributes['email_verified_at']);
        $user = User::create([
            ...$attributes,
            'status' => User::STATUS_INACTIVE,
            'email_verified_at' => null,
        ]);

        try {
            $this->sendOtp($user);

            return $user->refresh();
        } catch (Throwable $exception) {
            $user->delete();

            throw $exception;
        }
    }

    public function sendOtp(User $user): void
    {
        $otp = (string) random_int(100000, 999999);
        $expiresAt = now()->addHour();
        $cacheKey = $this->otpCacheKey($user->email);

        Cache::put($cacheKey, [
            'hash' => Hash::make($otp),
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);

        try {
            Mail::to($user->email)->send(new EmailVerificationOtp($otp));
        } catch (Throwable $exception) {
            Cache::forget($cacheKey);

            throw $exception;
        }
    }

    private function otpCacheKey(string $email): string
    {
        return 'email-verification-otp:'.strtolower(trim($email));
    }
}
