<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class QuotaExceededException extends DomainException
{
    public function __construct(int $availableDays, int $requestedDays)
    {
        parent::__construct(
            message: "Leave quota exceeded. Available: {$availableDays} day(s), requested: {$requestedDays} day(s).",
            errorCode: 'QUOTA_EXCEEDED',
            httpStatus: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
