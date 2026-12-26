<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register($request->toDTO());

        return ApiResponse::success(
            data: [
                'user' => new UserResource($result['user']),
                'token_type' => 'Bearer',
                'access_token' => $result['token'],
            ],
            message: 'User registered successfully.',
            status: Response::HTTP_CREATED,
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            (string) $request->validated('email'),
            (string) $request->validated('password'),
        );

        return ApiResponse::success(
            data: [
                'user' => new UserResource($result['user']),
                'token_type' => 'Bearer',
                'access_token' => $result['token'],
            ],
            message: 'Login successful.',
        );
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(
            data: new UserResource($request->user()),
            message: 'Authenticated user retrieved.',
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return ApiResponse::success(
            data: null,
            message: 'Logged out successfully.',
        );
    }
}
