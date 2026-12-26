<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class InvalidStateTransitionException extends DomainException
{
    public function __construct(string $currentStatus, string $targetStatus)
    {
        parent::__construct(
            message: "Cannot transition leave request from '{$currentStatus}' to '{$targetStatus}'.",
            errorCode: 'INVALID_STATUS_TRANSITION',
            httpStatus: Response::HTTP_CONFLICT,
        );
    }
}
