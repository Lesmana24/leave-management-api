<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class ZeroWorkingDaysException extends DomainException
{
    public function __construct(string $message = 'Selected date range contains zero working days (Monday-Friday).')
    {
        parent::__construct(
            message: $message,
            errorCode: 'ZERO_WORKING_DAYS',
            httpStatus: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
