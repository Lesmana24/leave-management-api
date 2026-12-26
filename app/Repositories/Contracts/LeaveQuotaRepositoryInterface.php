<?php

namespace App\Repositories\Contracts;

use App\Models\LeaveQuota;

interface LeaveQuotaRepositoryInterface
{
    public function findOrCreateForYear(string $userId, int $year): LeaveQuota;

    public function findOrCreateForYearWithLock(string $userId, int $year): LeaveQuota;

    public function updateBalances(LeaveQuota $quota, int $pendingDays, int $usedDays): LeaveQuota;
}
