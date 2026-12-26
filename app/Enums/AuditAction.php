<?php

namespace App\Enums;

enum AuditAction: string
{
    case CREATED = 'created';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
}
