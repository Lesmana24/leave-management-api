<?php

namespace App\Repositories\Eloquent;

use App\DTO\LeaveRequestFilterDTO;
use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentLeaveRequestRepository implements LeaveRequestRepositoryInterface
{
    public function create(array $attributes): LeaveRequest
    {
        $leaveRequest = new LeaveRequest;
        $leaveRequest->fill($attributes);
        $leaveRequest->forceFill([
            'status' => LeaveStatus::PENDING,
        ]);
        $leaveRequest->save();

        return $leaveRequest->load(['user', 'reviewer']);
    }

    public function findById(string $id): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->with(['user', 'reviewer', 'auditLogs.actor'])
            ->find($id);
    }

    public function findLockTarget(string $id): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->select(['id', 'user_id', 'quota_year'])
            ->find($id);
    }

    public function findByIdForUpdate(string $id): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    public function hasOverlappingRequest(string $userId, CarbonImmutable $startDate, CarbonImmutable $endDate): bool
    {
        return LeaveRequest::query()
            ->where('user_id', $userId)
            ->whereIn('status', [LeaveStatus::PENDING->value, LeaveStatus::APPROVED->value])
            ->whereDate('start_date', '<=', $endDate->toDateString())
            ->whereDate('end_date', '>=', $startDate->toDateString())
            ->exists();
    }

    public function paginateForUser(string $userId, LeaveRequestFilterDTO $filter): LengthAwarePaginator
    {
        $query = LeaveRequest::query()
            ->with(['reviewer'])
            ->where('user_id', $userId);

        if ($filter->status !== null) {
            $query->where('status', $filter->status);
        }

        if ($filter->year !== null) {
            $query->where('quota_year', $filter->year);
        }

        return $query
            ->orderByDesc('created_at')
            ->paginate($filter->perPage);
    }

    public function paginateForAdmin(LeaveRequestFilterDTO $filter): LengthAwarePaginator
    {
        $query = LeaveRequest::query()->with(['user', 'reviewer']);

        if ($filter->status !== null) {
            $query->where('status', $filter->status);
        }

        if ($filter->year !== null) {
            $query->where('quota_year', $filter->year);
        }

        if ($filter->userId !== null) {
            $query->where('user_id', $filter->userId);
        }

        if ($filter->search !== null && $filter->search !== '') {
            $term = '%'.strtolower($filter->search).'%';
            $query->where(function ($sub) use ($term) {
                $sub->whereRaw('LOWER(reason) LIKE ?', [$term])
                    ->orWhereHas('user', function ($userQuery) use ($term) {
                        $userQuery->whereRaw('LOWER(name) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$term]);
                    });
            });
        }

        return $query
            ->orderByDesc('created_at')
            ->paginate($filter->perPage);
    }
}
