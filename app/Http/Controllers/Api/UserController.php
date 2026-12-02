<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UserRequest;
use App\Models\User;
use App\Services\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $users = User::query()
            ->whereIn('role', [User::ROLE_CUSTOMER, User::ROLE_STAFF, User::ROLE_CINEMA_MANAGER])
            ->orderBy('user_id')
            ->paginate($input['per_page'] ?? 20);

        return ApiResponse::paginated($users, 'Users retrieved.');
    }

    public function show(User $user): JsonResponse
    {
        abort_unless(in_array($user->role, [
            User::ROLE_CUSTOMER,
            User::ROLE_STAFF,
            User::ROLE_CINEMA_MANAGER,
        ], true), 404);

        return ApiResponse::success($user, 'User retrieved.');
    }

    public function store(UserRequest $request, EmailVerificationService $verificationService): JsonResponse
    {
        $data = $request->validated();
        $data['email'] = strtolower($data['email']);
        $requestedRole = $data['role'] ?? User::ROLE_CUSTOMER;
        $data['role'] = in_array($requestedRole, [
            User::ROLE_CUSTOMER,
            User::ROLE_STAFF,
            User::ROLE_CINEMA_MANAGER,
        ], true) ? $requestedRole : User::ROLE_CUSTOMER;

        try {
            $user = $verificationService->createInactiveUser($data);
        } catch (Throwable $exception) {
            Log::error('Unable to send an account verification OTP.', [
                'email' => $data['email'],
                'exception' => $exception->getMessage(),
            ]);

            return ApiResponse::error('Could not send the verification email. Please try again.', 503);
        }

        return ApiResponse::success(
            $user,
            'User created as Inactive. A 6-digit verification code has been sent to their email.',
            201
        );
    }

    public function update(UserRequest $request, User $user): JsonResponse
    {
        abort_unless(in_array($user->role, [
            User::ROLE_CUSTOMER,
            User::ROLE_STAFF,
            User::ROLE_CINEMA_MANAGER,
        ], true), 404);

        $data = $request->validated();
        unset($data['password_confirmation']);

        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }

        $user->update($data);

        return ApiResponse::success($user->refresh(), 'User updated.');
    }

    public function destroy(User $user): JsonResponse
    {
        abort_unless(in_array($user->role, [
            User::ROLE_CUSTOMER,
            User::ROLE_STAFF,
            User::ROLE_CINEMA_MANAGER,
        ], true), 404);
        $user->update(['status' => 'inactive']);

        return ApiResponse::success($user->refresh(), 'User deactivated.');
    }
}
