<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiResponse::error(
                message: 'Unauthenticated.',
                errorCode: 'UNAUTHENTICATED',
                status: Response::HTTP_UNAUTHORIZED,
            );
        }

        if (! in_array($user->role->value, $roles, true)) {
            return ApiResponse::error(
                message: 'You do not have permission to access this resource.',
                errorCode: 'FORBIDDEN',
                status: Response::HTTP_FORBIDDEN,
            );
        }

        return $next($request);
    }
}
