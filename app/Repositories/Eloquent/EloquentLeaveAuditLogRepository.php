<?php

namespace App\Repositories\Eloquent;

use App\Models\LeaveAuditLog;
use App\Repositories\Contracts\LeaveAuditLogRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class EloquentLeaveAuditLogRepository implements LeaveAuditLogRepositoryInterface
{
    public function create(array $attributes): LeaveAuditLog
    {
        return LeaveAuditLog::query()->create($attributes);
    }

    public function getForLeaveRequest(string $leaveRequestId): Collection
    {
        return LeaveAuditLog::query()
            ->with('actor')
            ->where('leave_request_id', $leaveRequestId)
            ->orderBy('created_at')
            ->get();
    }
}
