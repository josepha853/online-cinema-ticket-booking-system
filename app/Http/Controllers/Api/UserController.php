<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UserRequest;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $users = User::query()->where('role', 'customer')->orderBy('user_id')
            ->paginate($input['per_page'] ?? 20);

        return ApiResponse::paginated($users, 'Users retrieved.');
    }

    public function show(User $user): JsonResponse
    {
        abort_unless($user->role === 'customer', 404);

        return ApiResponse::success($user, 'User retrieved.');
    }

    public function store(UserRequest $request): JsonResponse
    {
        $data = $request->validated();
        unset($data['password_confirmation']);
        $data['email'] = strtolower($data['email']);
        $data['role'] = 'customer';
        $data['status'] ??= 'active';

        $user = User::create($data);

        return ApiResponse::success($user->refresh(), 'User created.', 201);
    }

    public function update(UserRequest $request, User $user): JsonResponse
    {
        abort_unless($user->role === 'customer', 404);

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
        abort_unless($user->role === 'customer', 404);
        $user->update(['status' => 'inactive']);

        return ApiResponse::success($user->refresh(), 'User deactivated.');
    }
}
