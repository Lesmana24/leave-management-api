<?php

namespace App\Repositories\Contracts;

use App\Models\LeaveAuditLog;
use Illuminate\Database\Eloquent\Collection;

interface LeaveAuditLogRepositoryInterface
{
    public function create(array $attributes): LeaveAuditLog;

    public function getForLeaveRequest(string $leaveRequestId): Collection;
}
