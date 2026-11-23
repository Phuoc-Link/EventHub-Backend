<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        // Route /me lấy hồ sơ của chính tài khoản đã xác thực bằng token.
        $user = $request->user();
        Gate::authorize('view', $user);

        return ApiResponse::success(UserResource::make($user)->resolve($request));
    }

    public function update(UpdateProfileRequest $request, ProfileService $profiles): JsonResponse
    {
        $profile = $profiles->update($request->user(), $request->validated());

        return ApiResponse::success(UserResource::make($profile)->resolve($request));
    }
}
