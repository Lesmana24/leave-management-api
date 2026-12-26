<?php

namespace App\Repositories\Eloquent;

use App\Models\LeaveQuota;
use App\Repositories\Contracts\LeaveQuotaRepositoryInterface;

class EloquentLeaveQuotaRepository implements LeaveQuotaRepositoryInterface
{
    public function findOrCreateForYear(string $userId, int $year): LeaveQuota
    {
        return LeaveQuota::query()->firstOrCreate(
            ['user_id' => $userId, 'year' => $year],
            [
                'annual_limit' => (int) config('leave.annual_limit', 12),
                'pending_days' => 0,
                'used_days' => 0,
            ],
        );
    }

    public function findOrCreateForYearWithLock(string $userId, int $year): LeaveQuota
    {
        $quota = LeaveQuota::query()
            ->where('user_id', $userId)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($quota !== null) {
            return $quota;
        }

        LeaveQuota::query()->insertOrIgnore([
            'id' => (string) str()->uuid(),
            'user_id' => $userId,
            'year' => $year,
            'annual_limit' => (int) config('leave.annual_limit', 12),
            'pending_days' => 0,
            'used_days' => 0,
            'updated_at' => now(),
        ]);

        return LeaveQuota::query()
            ->where('user_id', $userId)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function updateBalances(LeaveQuota $quota, int $pendingDays, int $usedDays): LeaveQuota
    {
        $quota->pending_days = $pendingDays;
        $quota->used_days = $usedDays;
        $quota->updated_at = now();
        $quota->save();

        return $quota;
    }
}
