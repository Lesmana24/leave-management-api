<?php

namespace App\Services;

use App\DTO\CreateLeaveRequestDTO;
use App\DTO\LeaveRequestFilterDTO;
use App\Enums\AuditAction;
use App\Enums\LeaveStatus;
use App\Exceptions\CrossYearLeaveException;
use App\Exceptions\DateOverlapException;
use App\Exceptions\QuotaExceededException;
use App\Exceptions\ZeroWorkingDaysException;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Repositories\Contracts\LeaveAuditLogRepositoryInterface;
use App\Repositories\Contracts\LeaveQuotaRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LeaveRequestService
{
    public function __construct(
        private readonly LeaveRequestRepositoryInterface $leaveRequests,
        private readonly LeaveQuotaRepositoryInterface $quotas,
        private readonly LeaveAuditLogRepositoryInterface $auditLogs,
        private readonly AttachmentService $attachments,
    ) {}

    public function calculateWorkingDays(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $days = 0;
        $cursor = $start->startOfDay();
        $last = $end->startOfDay();

        while ($cursor->lessThanOrEqualTo($last)) {
            if (! $cursor->isWeekend()) {
                $days++;
            }
            $cursor = $cursor->addDay();
        }

        return $days;
    }

    public function submit(User $user, CreateLeaveRequestDTO $dto): LeaveRequest
    {
        if ($dto->startDate->year !== $dto->endDate->year) {
            throw new CrossYearLeaveException;
        }

        $totalDays = $this->calculateWorkingDays($dto->startDate, $dto->endDate);

        if ($totalDays === 0) {
            throw new ZeroWorkingDaysException;
        }

        $quotaYear = $dto->startDate->year;
        $storedFile = $this->attachments->store($dto->attachment);

        try {
            return DB::transaction(function () use ($user, $dto, $quotaYear, $totalDays, $storedFile) {
                // Consistent lock order: ALWAYS lock leave_quotas first to prevent deadlocks.
                $quota = $this->quotas->findOrCreateForYearWithLock($user->id, $quotaYear);

                if ($this->leaveRequests->hasOverlappingRequest($user->id, $dto->startDate, $dto->endDate)) {
                    throw new DateOverlapException;
                }

                $availableDays = $quota->annual_limit - ($quota->used_days + $quota->pending_days);

                if ($totalDays > $availableDays) {
                    throw new QuotaExceededException($availableDays, $totalDays);
                }

                $this->quotas->updateBalances(
                    quota: $quota,
                    pendingDays: $quota->pending_days + $totalDays,
                    usedDays: $quota->used_days,
                );

                $leaveRequest = $this->leaveRequests->create([
                    'user_id' => $user->id,
                    'quota_year' => $quotaYear,
                    'start_date' => $dto->startDate->toDateString(),
                    'end_date' => $dto->endDate->toDateString(),
                    'total_days' => $totalDays,
                    'reason' => $dto->reason,
                    'attachment_path' => $storedFile['path'],
                    'attachment_original_name' => $storedFile['original_name'],
                    'attachment_mime' => $storedFile['mime'],
                    'attachment_size' => $storedFile['size'],
                ]);

                $this->auditLogs->create([
                    'leave_request_id' => $leaveRequest->id,
                    'actor_id' => $user->id,
                    'action' => AuditAction::CREATED,
                    'from_status' => null,
                    'to_status' => LeaveStatus::PENDING->value,
                    'note' => 'Leave request submitted.',
                    'metadata' => [
                        'total_days' => $totalDays,
                        'quota_year' => $quotaYear,
                    ],
                ]);

                return $leaveRequest->load(['auditLogs.actor']);
            });
        } catch (Throwable $e) {
            // Orphan file cleanup on any transaction failure.
            $this->attachments->delete($storedFile['path']);
            throw $e;
        }
    }

    public function getQuotaSummary(User $user, ?int $year = null): LeaveQuota
    {
        $targetYear = $year ?? CarbonImmutable::now(config('leave.timezone', 'Asia/Jakarta'))->year;

        return $this->quotas->findOrCreateForYear($user->id, $targetYear);
    }

    public function listOwn(User $user, LeaveRequestFilterDTO $filter): LengthAwarePaginator
    {
        return $this->leaveRequests->paginateForUser($user->id, $filter);
    }

    public function getDetailAuthorized(User $user, string $leaveRequestId): LeaveRequest
    {
        $leaveRequest = $this->leaveRequests->findById($leaveRequestId);

        if ($leaveRequest === null) {
            throw (new ModelNotFoundException)->setModel(LeaveRequest::class, [$leaveRequestId]);
        }

        $this->authorizeView($user, $leaveRequest);

        return $leaveRequest;
    }

    public function downloadAttachmentAuthorized(User $user, string $leaveRequestId): StreamedResponse
    {
        $leaveRequest = $this->getDetailAuthorized($user, $leaveRequestId);

        return $this->attachments->streamDownload($leaveRequest);
    }

    public function getAuditLogsAuthorized(User $user, string $leaveRequestId): Collection
    {
        $leaveRequest = $this->getDetailAuthorized($user, $leaveRequestId);

        return $this->auditLogs->getForLeaveRequest($leaveRequest->id);
    }

    private function authorizeView(User $user, LeaveRequest $leaveRequest): void
    {
        if (! $user->isAdmin() && $leaveRequest->user_id !== $user->id) {
            throw new AuthorizationException('You are not authorized to access this leave request.');
        }
    }
}
