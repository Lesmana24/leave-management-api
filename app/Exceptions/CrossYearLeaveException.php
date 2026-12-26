<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class CrossYearLeaveException extends DomainException
{
    public function __construct(string $message = 'Leave requests cannot span across different calendar years.')
    {
        parent::__construct(
            message: $message,
            errorCode: 'CROSS_YEAR_NOT_ALLOWED',
            httpStatus: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
