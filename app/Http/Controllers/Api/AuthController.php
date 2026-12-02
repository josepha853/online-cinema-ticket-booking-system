<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ForgotPasswordRequest;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\RegisterRequest;
use App\Http\Requests\Api\ResetPasswordRequest;
use App\Http\Requests\Api\UpdateProfileRequest;
use App\Http\Requests\Api\UpdatePasswordRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, EmailVerificationService $verificationService): JsonResponse
    {
        $data = $request->validated();
        unset($data['password_confirmation']);
        $data['email'] = strtolower($data['email']);
        $data['role'] = User::ROLE_CUSTOMER;
        $data['status'] = 'inactive';

        $user = User::create($data);

        try {
            $verificationService->sendOtp($user);
        } catch (Throwable $exception) {
            Cache::forget($this->otpCacheKey($user->email));
            $user->delete();
            Log::error('Unable to send email verification OTP.', [
                'email' => $user->email,
                'exception' => $exception->getMessage(),
            ]);
            return ApiResponse::error('Could not send the verification email. Please try again.', 503);
        }

        return ApiResponse::success(
            ['email' => $user->email],
            'Account created. Check your email for the 6-digit verification code.',
            201
        );
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'digits:6'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        if (! $user) {
            throw ValidationException::withMessages(['email' => ['Account not found.']]);
        }

        $record = Cache::get($this->otpCacheKey($email));
        if (! is_array($record)
            || ! Hash::check($validated['otp'], $record['hash'])
            || now()->timestamp > $record['expires_at']) {
            throw ValidationException::withMessages(['otp' => ['The verification code is invalid or expired.']]);
        }

        if ($user->status === User::STATUS_SUSPENDED) {
            throw ValidationException::withMessages(['email' => ['This account cannot be activated.']]);
        }

        Cache::forget($this->otpCacheKey($email));
        DB::transaction(function () use ($user): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if ($user->email_verified_at && $user->status === User::STATUS_ACTIVE) {
                return;
            }

            $user->forceFill([
                'email_verified_at' => now(),
                'status' => User::STATUS_ACTIVE,
            ])->save();

            AuditLog::query()->create([
                'user_id' => $user->getKey(),
                'action' => 'user.account_activated',
                'target_table' => 'users',
                'target_id' => (string) $user->getKey(),
                'details' => ['source' => 'email_verification_otp'],
            ]);
        });
        $user->refresh();

        $token = $user->createToken('cinema-api')->plainTextToken;

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->refresh(),
        ], 'Email verified. Your account is now active.');
    }

    public function resendOtp(Request $request, EmailVerificationService $verificationService): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);
        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        if (! $user) {
            return ApiResponse::success(['email' => $email], 'If the account exists, a new OTP was sent.', 202);
        }
        if ($user->email_verified_at) {
            return ApiResponse::success(['email' => $email], 'This email is already verified.');
        }

        try {
            $verificationService->sendOtp($user);
        } catch (Throwable $exception) {
            Cache::forget($this->otpCacheKey($email));
            Log::error('Unable to resend email verification OTP.', [
                'email' => $email,
                'exception' => $exception->getMessage(),
            ]);
            return ApiResponse::error('Could not send the verification email. Please try again.', 503);
        }

        return ApiResponse::success(['email' => $email], 'A new 6-digit OTP was sent.');
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return ApiResponse::error('Invalid credentials.', 401);
        }

        if ($user->email_verified_at === null || $user->status !== User::STATUS_ACTIVE) {
            return ApiResponse::error(
                'Your account is currently inactive. Please check your email to verify and activate your account.',
                403
            );
        }

        $token = $user->createToken('cinema-api')->plainTextToken;

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $user,
        ], 'Signed in.');
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();
        if (! $user) {
            return ApiResponse::success(
                null,
                'If an account exists for that email, password reset instructions will be sent.',
                202
            );
        }

        if (app()->environment('local', 'testing')) {
            Password::sendResetLink($request->validated());
            return ApiResponse::success(
                null,
                'If an account exists for that email, password reset instructions will be sent.',
                202
            );
        }

        Password::sendResetLink($request->validated());

        return ApiResponse::success(
            null,
            'If an account exists for that email, password reset instructions will be sent.',
            202
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();
            $user->tokens()->delete();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => ['The password reset link is invalid or expired.'],
            ]);
        }

        return ApiResponse::success(null, 'Password has been reset.');
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return ApiResponse::success(null, 'Signed out.');
    }

    public function user(Request $request): JsonResponse
    {
        return ApiResponse::success($request->user(), 'Authenticated user.');
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        return ApiResponse::success($user->refresh(), 'Profile updated.');
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update(['password' => $data['password']]);
        $currentToken = $user->currentAccessToken();

        if ($currentToken instanceof PersonalAccessToken) {
            $user->tokens()->whereKeyNot($currentToken->getKey())->delete();
        } else {
            $user->tokens()->delete();
        }

        return ApiResponse::success(null, 'Password updated. Other sessions were signed out.');
    }

    private function otpCacheKey(string $email): string
    {
        return 'email-verification-otp:' . strtolower(trim($email));
    }
}
