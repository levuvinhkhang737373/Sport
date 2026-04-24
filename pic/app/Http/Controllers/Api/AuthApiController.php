<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthSessionResource;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthApiController extends Controller
{
    use ApiResponse;

    public function login(Request $request): JsonResponse
    {
        try {
            $credentials = $request->validate([
                'username' => ['required', 'string'],
                'password' => ['required', 'string'],
                'remember' => ['nullable', 'boolean'],
            ]);

            $user = User::query()->where('username', $credentials['username'])->first();

            if (! $user || ! Hash::check($credentials['password'], $user->password)) {
                return $this->responseJson(false, 'Sai tên đăng nhập hoặc mật khẩu.', 422, '', 422);
            }

            $plainTextToken = $user->createToken($request->userAgent() ?: 'web-client')->plainTextToken;

            return $this->responseJson(true, 'Đăng nhập thành công', 200, new AuthSessionResource([
                'access_token' => $plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => null,
                'user' => $user,
            ]), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof \Illuminate\Validation\ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function register(Request $request): JsonResponse
    {
        try {
            $data = $request->validate([
                'username' => ['required', 'string', 'min:3', 'max:50', 'alpha_dash', Rule::unique('users', 'username')],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ]);

            $user = User::query()->create([
                'username' => $data['username'],
                'name' => $data['name'],
                'role' => 'member',
                'password' => $data['password'],
            ]);

            $plainTextToken = $user->createToken($request->userAgent() ?: 'web-client')->plainTextToken;

            return $this->responseJson(true, 'Đăng ký thành công', 201, new AuthSessionResource([
                'access_token' => $plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => null,
                'user' => $user,
            ]), 201);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof \Illuminate\Validation\ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function me(Request $request): JsonResponse
    {
        try {
            return $this->responseJson(true, 'Lấy thông tin người dùng thành công', 200, new AuthUserResource($request->user()), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof \Illuminate\Validation\ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function logout(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if ($user?->currentAccessToken()) {
                $user->currentAccessToken()->delete();
            }

            return $this->responseJson(true, 'Đăng xuất thành công', 200, null, 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof \Illuminate\Validation\ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }
}
