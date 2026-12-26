<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\EnsureRole;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $shouldRenderJson = static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(function (DomainException $e, Request $request) use ($shouldRenderJson) {
            if (! $shouldRenderJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: $e->getMessage(),
                errorCode: $e->errorCode,
                status: $e->httpStatus,
                errors: $e->errors,
            );
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($shouldRenderJson) {
            if (! $shouldRenderJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: $e->getMessage() ?: 'The given data was invalid.',
                errorCode: 'VALIDATION_ERROR',
                status: Response::HTTP_UNPROCESSABLE_ENTITY,
                errors: $e->errors(),
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($shouldRenderJson) {
            if (! $shouldRenderJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: $e->getMessage() ?: 'Unauthenticated.',
                errorCode: 'UNAUTHENTICATED',
                status: Response::HTTP_UNAUTHORIZED,
            );
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($shouldRenderJson) {
            if (! $shouldRenderJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: $e->getMessage() ?: 'You do not have permission to perform this action.',
                errorCode: 'FORBIDDEN',
                status: Response::HTTP_FORBIDDEN,
            );
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($shouldRenderJson) {
            if (! $shouldRenderJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: 'Resource not found.',
                errorCode: 'NOT_FOUND',
                status: Response::HTTP_NOT_FOUND,
            );
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($shouldRenderJson) {
            if (! $shouldRenderJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: 'Too many requests. Please slow down.',
                errorCode: 'TOO_MANY_REQUESTS',
                status: Response::HTTP_TOO_MANY_REQUESTS,
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($shouldRenderJson) {
            if (! $shouldRenderJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: 'An unexpected server error occurred.',
                errorCode: 'INTERNAL_SERVER_ERROR',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        });
    })->create();
