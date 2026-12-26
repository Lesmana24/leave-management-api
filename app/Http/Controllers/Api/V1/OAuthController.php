<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\OAuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class OAuthController extends Controller
{
    public function __construct(
        private readonly OAuthService $oauthService,
    ) {}

    public function redirect(string $provider): JsonResponse
    {
        $authUrl = $this->oauthService->getRedirectUrl($provider);

        return ApiResponse::success(
            data: [
                'provider' => strtolower($provider),
                'auth_url' => $authUrl,
            ],
            message: 'OAuth authorization URL generated.',
        );
    }

    public function callback(string $provider): JsonResponse
    {
        $result = $this->oauthService->handleCallback($provider);

        return ApiResponse::success(
            data: [
                'user' => new UserResource($result['user']),
                'token_type' => 'Bearer',
                'access_token' => $result['token'],
                'is_new_user' => $result['is_new_user'],
            ],
            message: 'OAuth authentication successful.',
        );
    }
}
