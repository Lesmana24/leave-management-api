<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class DateOverlapException extends DomainException
{
    public function __construct(string $message = 'Leave request dates overlap with an existing pending or approved request.')
    {
        parent::__construct(
            message: $message,
            errorCode: 'DATE_OVERLAP',
            httpStatus: Response::HTTP_CONFLICT,
        );
    }
}
