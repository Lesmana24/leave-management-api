<?php

namespace Tests\Unit;

use App\Repositories\Contracts\LeaveAuditLogRepositoryInterface;
use App\Repositories\Contracts\LeaveQuotaRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Services\AttachmentService;
use App\Services\LeaveRequestService;
use Carbon\CarbonImmutable;
use Mockery;
use PHPUnit\Framework\TestCase;

class WorkingDaysCalculatorTest extends TestCase
{
    private LeaveRequestService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new LeaveRequestService(
            Mockery::mock(LeaveRequestRepositoryInterface::class),
            Mockery::mock(LeaveQuotaRepositoryInterface::class),
            Mockery::mock(LeaveAuditLogRepositoryInterface::class),
            Mockery::mock(AttachmentService::class),
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_single_working_day_returns_one(): void
    {
        $start = CarbonImmutable::parse('2026-11-02', 'Asia/Jakarta'); // Monday
        $this->assertSame(1, $this->service->calculateWorkingDays($start, $start));
    }

    public function test_single_weekend_day_returns_zero(): void
    {
        $saturday = CarbonImmutable::parse('2026-11-07', 'Asia/Jakarta');
        $sunday = CarbonImmutable::parse('2026-11-08', 'Asia/Jakarta');

        $this->assertSame(0, $this->service->calculateWorkingDays($saturday, $saturday));
        $this->assertSame(0, $this->service->calculateWorkingDays($sunday, $sunday));
    }

    public function test_full_weekend_returns_zero(): void
    {
        $saturday = CarbonImmutable::parse('2026-11-07', 'Asia/Jakarta');
        $sunday = CarbonImmutable::parse('2026-11-08', 'Asia/Jakarta');

        $this->assertSame(0, $this->service->calculateWorkingDays($saturday, $sunday));
    }

    public function test_range_across_weekend_counts_only_weekdays(): void
    {
        $friday = CarbonImmutable::parse('2026-11-06', 'Asia/Jakarta');
        $monday = CarbonImmutable::parse('2026-11-09', 'Asia/Jakarta');

        $this->assertSame(2, $this->service->calculateWorkingDays($friday, $monday));
    }

    public function test_two_full_weeks_return_ten_working_days(): void
    {
        $start = CarbonImmutable::parse('2026-11-02', 'Asia/Jakarta'); // Monday
        $end = CarbonImmutable::parse('2026-11-15', 'Asia/Jakarta');   // Sunday (2 weeks)

        $this->assertSame(10, $this->service->calculateWorkingDays($start, $end));
    }
}
