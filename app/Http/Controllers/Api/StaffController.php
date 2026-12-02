<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StaffRequest;
use App\Models\User;
use App\Services\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class StaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $staff = User::query()->whereIn('role', [User::ROLE_STAFF, User::ROLE_CINEMA_MANAGER])->orderBy('user_id')
            ->paginate($input['per_page'] ?? 20);

        return ApiResponse::paginated($staff, 'Staff accounts retrieved.');
    }

    public function show(User $staff): JsonResponse
    {
        abort_unless(in_array($staff->role, [User::ROLE_STAFF, User::ROLE_CINEMA_MANAGER], true), 404);

        return ApiResponse::success($staff, 'Staff account retrieved.');
    }

    public function store(StaffRequest $request, EmailVerificationService $verificationService): JsonResponse
    {
        $data = $request->validated();
        $data['email'] = strtolower($data['email']);
        $data['role'] ??= User::ROLE_STAFF;

        try {
            $staff = $verificationService->createInactiveUser($data);
        } catch (Throwable $exception) {
            Log::error('Unable to send a staff account verification OTP.', [
                'email' => $data['email'],
                'exception' => $exception->getMessage(),
            ]);

            return ApiResponse::error('Could not send the verification email. Please try again.', 503);
        }

        return ApiResponse::success(
            $staff,
            'User created as Inactive. A 6-digit verification code has been sent to their email.',
            201
        );
    }

    public function update(StaffRequest $request, User $staff): JsonResponse
    {
        abort_unless(in_array($staff->role, [User::ROLE_STAFF, User::ROLE_CINEMA_MANAGER], true), 404);

        $data = $request->validated();
        unset($data['password_confirmation']);

        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }

        $staff->update($data);

        return ApiResponse::success($staff->refresh(), 'Staff account updated.');
    }

    public function destroy(User $staff): JsonResponse
    {
        abort_unless(in_array($staff->role, [User::ROLE_STAFF, User::ROLE_CINEMA_MANAGER], true), 404);
        $staff->update(['status' => 'inactive']);

        return ApiResponse::success($staff->refresh(), 'Staff account deactivated.');
    }
}
