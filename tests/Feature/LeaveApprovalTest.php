<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\LeaveQuota;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LeaveApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private_attachments');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-02 09:00:00', 'Asia/Jakarta'));
        Carbon::setTestNow(Carbon::parse('2026-11-02 09:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createPendingLeaveRequest(User $employee): string
    {
        Sanctum::actingAs($employee);

        $response = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-09', // Monday
            'end_date' => '2026-11-11',   // Wednesday (3 working days)
            'reason' => 'Keperluan keluarga',
            'attachment' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        return (string) $response->json('data.leave_request.id');
    }

    public function test_t_ap_01_admin_approves_leave_request(): void
    {
        $employee = User::factory()->employee()->create();
        $admin = User::factory()->admin()->create();
        $leaveId = $this->createPendingLeaveRequest($employee);

        Sanctum::actingAs($admin);

        $response = $this->patchJson("/api/v1/admin/leave-requests/{$leaveId}/approve", [
            'review_note' => 'Disetujui, selamat beristirahat.',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewer.id', $admin->id);

        $quota = LeaveQuota::query()->where('user_id', $employee->id)->where('year', 2026)->firstOrFail();
        $this->assertSame(0, $quota->pending_days);
        $this->assertSame(3, $quota->used_days);
        $this->assertSame(9, $quota->available_days);

        $this->assertDatabaseHas('leave_audit_logs', [
            'leave_request_id' => $leaveId,
            'actor_id' => $admin->id,
            'action' => AuditAction::APPROVED->value,
            'from_status' => 'pending',
            'to_status' => 'approved',
        ]);
    }

    public function test_t_ap_02_admin_reject_without_note_returns_422(): void
    {
        $employee = User::factory()->employee()->create();
        $admin = User::factory()->admin()->create();
        $leaveId = $this->createPendingLeaveRequest($employee);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/leave-requests/{$leaveId}/reject", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');
    }

    public function test_t_ap_03_admin_rejects_with_note_and_releases_pending_quota(): void
    {
        $employee = User::factory()->employee()->create();
        $admin = User::factory()->admin()->create();
        $leaveId = $this->createPendingLeaveRequest($employee);

        Sanctum::actingAs($admin);

        $response = $this->patchJson("/api/v1/admin/leave-requests/{$leaveId}/reject", [
            'review_note' => 'Tanggal berbenturan dengan jadwal release.',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.review_note', 'Tanggal berbenturan dengan jadwal release.');

        $quota = LeaveQuota::query()->where('user_id', $employee->id)->where('year', 2026)->firstOrFail();
        $this->assertSame(0, $quota->pending_days);
        $this->assertSame(0, $quota->used_days);
        $this->assertSame(12, $quota->available_days);

        $this->assertDatabaseHas('leave_audit_logs', [
            'leave_request_id' => $leaveId,
            'actor_id' => $admin->id,
            'action' => AuditAction::REJECTED->value,
            'from_status' => 'pending',
            'to_status' => 'rejected',
        ]);
    }

    public function test_t_ap_04_double_approve_or_transition_from_final_state_returns_409(): void
    {
        $employee = User::factory()->employee()->create();
        $admin = User::factory()->admin()->create();
        $leaveId = $this->createPendingLeaveRequest($employee);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/leave-requests/{$leaveId}/approve")->assertOk();

        $this->patchJson("/api/v1/admin/leave-requests/{$leaveId}/approve")
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'INVALID_STATUS_TRANSITION');

        $this->patchJson("/api/v1/admin/leave-requests/{$leaveId}/reject", [
            'review_note' => 'Mencoba membatalkan yang sudah disetujui.',
        ])
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'INVALID_STATUS_TRANSITION');
    }
}
