<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class UnsupportedOAuthProviderException extends DomainException
{
    public function __construct(string $provider)
    {
        parent::__construct(
            message: "OAuth provider '{$provider}' is not supported.",
            errorCode: 'UNSUPPORTED_OAUTH_PROVIDER',
            httpStatus: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
