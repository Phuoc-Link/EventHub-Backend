<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Auth\LoginRequest;
use App\Http\Requests\V1\Auth\RegisterRequest;
use App\Http\Resources\V1\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use App\Support\BusinessClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, AuthService $auth): JsonResponse
    {
        $user = $auth->register($request->validated());

        return ApiResponse::success(UserResource::make($user)->resolve($request), 201);
    }

    public function login(LoginRequest $request, AuthService $auth, BusinessClock $clock): JsonResponse
    {
        $result = $auth->login($request->validated(), (string) $request->ip());

        if ($result === null) {
            // Email sai và mật khẩu sai dùng chung một phản hồi.
            return ApiResponse::error('INVALID_CREDENTIALS', 'Email hoặc mật khẩu không chính xác.', 422);
        }

        // Trả token mới cho thiết bị và đổi giờ hết hạn sang giờ Việt Nam.
        return ApiResponse::success([
            'token' => $result['token']->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $clock->formatTimestamp($result['token']->accessToken->expires_at),
            'user' => UserResource::make($result['user'])->resolve($request),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        if ($request->all() !== []) {
            throw ValidationException::withMessages(
                array_fill_keys(array_keys($request->all()), 'Trường này không được hỗ trợ.')
            );
        }

        // Thu hồi đúng token đã xác thực yêu cầu này. Các thiết bị khác giữ phiên riêng.
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null);
    }
}
