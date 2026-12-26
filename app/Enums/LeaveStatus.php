<?php

namespace App\Enums;

enum LeaveStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    public function isFinal(): bool
    {
        return $this === self::APPROVED || $this === self::REJECTED;
    }
}
