<?php

use App\Http\Controllers\Api\V1\AdminLeaveController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LeaveRequestController;
use App\Http\Controllers\Api\V1\OAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);

    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('/register', [AuthController::class, 'register']);
            Route::post('/login', [AuthController::class, 'login']);
            Route::get('/oauth/{provider}/redirect', [OAuthController::class, 'redirect']);
            Route::get('/oauth/{provider}/callback', [OAuthController::class, 'callback']);
        });

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me/leave-quota', [LeaveRequestController::class, 'quota']);

        Route::middleware('role:employee')->group(function () {
            Route::post('/leave-requests', [LeaveRequestController::class, 'store']);
            // Must be registered BEFORE /leave-requests/{id}
            Route::get('/leave-requests/my', [LeaveRequestController::class, 'myRequests']);
        });

        // Owner or Admin (anti-IDOR enforced in LeaveRequestService)
        Route::get('/leave-requests/{id}', [LeaveRequestController::class, 'show'])->whereUuid('id');
        Route::get('/leave-requests/{id}/attachment', [LeaveRequestController::class, 'downloadAttachment'])->whereUuid('id');
        Route::get('/leave-requests/{id}/audit-logs', [LeaveRequestController::class, 'auditLogs'])->whereUuid('id');

        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('/leave-requests', [AdminLeaveController::class, 'index']);
            Route::patch('/leave-requests/{id}/approve', [AdminLeaveController::class, 'approve'])->whereUuid('id');
            Route::patch('/leave-requests/{id}/reject', [AdminLeaveController::class, 'reject'])->whereUuid('id');
        });
    });
});
