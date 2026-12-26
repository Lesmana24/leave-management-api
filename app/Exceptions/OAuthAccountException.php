<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class OAuthAccountException extends DomainException
{
    public function __construct(string $message = 'Unable to authenticate with OAuth provider.')
    {
        parent::__construct(
            message: $message,
            errorCode: 'OAUTH_ERROR',
            httpStatus: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
