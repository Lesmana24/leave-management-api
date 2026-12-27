<?php

namespace App\Repositories\Contracts;

use App\DTO\LeaveRequestFilterDTO;
use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

interface LeaveRequestRepositoryInterface
{
    public function create(array $attributes): LeaveRequest;

    public function findById(string $id): ?LeaveRequest;

    public function findLockTarget(string $id): ?LeaveRequest;

    public function findByIdForUpdate(string $id): ?LeaveRequest;

    public function hasOverlappingRequest(string $userId, CarbonImmutable $startDate, CarbonImmutable $endDate): bool;

    public function paginateForUser(string $userId, LeaveRequestFilterDTO $filter): LengthAwarePaginator;

    public function paginateForAdmin(LeaveRequestFilterDTO $filter): LengthAwarePaginator;
}
