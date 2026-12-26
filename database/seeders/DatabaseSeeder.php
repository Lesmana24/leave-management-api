<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\LeaveQuota;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $currentYear = CarbonImmutable::now(config('leave.timezone', 'Asia/Jakarta'))->year;
        $annualLimit = (int) config('leave.annual_limit', 12);

        $admin = User::query()->firstOrNew(['email' => 'admin@example.com']);
        if (! $admin->exists) {
            $admin->forceFill([
                'name' => 'Admin HR',
                'email' => 'admin@example.com',
                'password' => 'password123',
                'role' => UserRole::ADMIN,
                'email_verified_at' => now(),
            ])->save();
        }

        $employee = User::query()->firstOrNew(['email' => 'employee@example.com']);
        if (! $employee->exists) {
            $employee->forceFill([
                'name' => 'Budi Santoso',
                'email' => 'employee@example.com',
                'password' => 'password123',
                'role' => UserRole::EMPLOYEE,
                'email_verified_at' => now(),
            ])->save();
        }

        foreach ([$admin, $employee] as $user) {
            LeaveQuota::query()->firstOrCreate(
                ['user_id' => $user->id, 'year' => $currentYear],
                [
                    'annual_limit' => $annualLimit,
                    'pending_days' => 0,
                    'used_days' => 0,
                ],
            );
        }
    }
}
