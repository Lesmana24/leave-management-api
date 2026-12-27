<?php

namespace App\Services;

use App\DTO\LeaveRequestFilterDTO;
use App\Enums\AuditAction;
use App\Enums\LeaveStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Repositories\Contracts\LeaveAuditLogRepositoryInterface;
use App\Repositories\Contracts\LeaveQuotaRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class LeaveApprovalService
{
    public function __construct(
        private readonly LeaveRequestRepositoryInterface $leaveRequests,
        private readonly LeaveQuotaRepositoryInterface $quotas,
        private readonly LeaveAuditLogRepositoryInterface $auditLogs,
    ) {}

    public function listAll(LeaveRequestFilterDTO $filter): LengthAwarePaginator
    {
        return $this->leaveRequests->paginateForAdmin($filter);
    }

    public function approve(User $admin, string $leaveRequestId, ?string $reviewNote = null): LeaveRequest
    {
        return $this->transition(
            admin: $admin,
            leaveRequestId: $leaveRequestId,
            targetStatus: LeaveStatus::APPROVED,
            action: AuditAction::APPROVED,
            reviewNote: $reviewNote,
        );
    }

    public function reject(User $admin, string $leaveRequestId, string $reviewNote): LeaveRequest
    {
        return $this->transition(
            admin: $admin,
            leaveRequestId: $leaveRequestId,
            targetStatus: LeaveStatus::REJECTED,
            action: AuditAction::REJECTED,
            reviewNote: $reviewNote,
        );
    }

    private function transition(
        User $admin,
        string $leaveRequestId,
        LeaveStatus $targetStatus,
        AuditAction $action,
        ?string $reviewNote,
    ): LeaveRequest {
        // Lightweight lookup (no eager-loading) to determine lock keys before transaction.
        $snapshot = $this->leaveRequests->findLockTarget($leaveRequestId);

        if ($snapshot === null) {
            throw (new ModelNotFoundException)->setModel(LeaveRequest::class, [$leaveRequestId]);
        }

        return DB::transaction(function () use ($admin, $snapshot, $targetStatus, $action, $reviewNote) {
            // Consistent lock order: ALWAYS lock leave_quotas FIRST, then leave_requests.
            $quota = $this->quotas->findOrCreateForYearWithLock($snapshot->user_id, $snapshot->quota_year);
            $leaveRequest = $this->leaveRequests->findByIdForUpdate($snapshot->id);

            if ($leaveRequest === null) {
                throw (new ModelNotFoundException)->setModel(LeaveRequest::class, [$snapshot->id]);
            }

            if ($leaveRequest->status !== LeaveStatus::PENDING) {
                throw new InvalidStateTransitionException(
                    currentStatus: $leaveRequest->status->value,
                    targetStatus: $targetStatus->value,
                );
            }

            $newPendingDays = $quota->pending_days - $leaveRequest->total_days;
            $newUsedDays = $targetStatus === LeaveStatus::APPROVED
                ? $quota->used_days + $leaveRequest->total_days
                : $quota->used_days;

            $this->quotas->updateBalances(
                quota: $quota,
                pendingDays: $newPendingDays,
                usedDays: $newUsedDays,
            );

            $fromStatus = $leaveRequest->status->value;

            $leaveRequest->forceFill([
                'status' => $targetStatus,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $reviewNote,
            ])->save();

            $this->auditLogs->create([
                'leave_request_id' => $leaveRequest->id,
                'actor_id' => $admin->id,
                'action' => $action,
                'from_status' => $fromStatus,
                'to_status' => $targetStatus->value,
                'note' => $reviewNote,
                'metadata' => [
                    'total_days' => $leaveRequest->total_days,
                    'quota_year' => $leaveRequest->quota_year,
                ],
            ]);

            return $leaveRequest->load(['user', 'reviewer', 'auditLogs.actor']);
        });
    }
}
