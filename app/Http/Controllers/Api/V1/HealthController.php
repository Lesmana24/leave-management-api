<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(
            data: [
                'status' => 'healthy',
                'timestamp' => now(config('leave.timezone', 'Asia/Jakarta'))->toIso8601String(),
            ],
            message: 'API is running.',
        );
    }
}
