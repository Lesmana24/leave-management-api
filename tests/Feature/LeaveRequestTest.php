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

class LeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private_attachments');
        // Fixed Monday in Asia/Jakarta so weekday/weekend tests are deterministic.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-02 09:00:00', 'Asia/Jakarta'));
        Carbon::setTestNow(Carbon::parse('2026-11-02 09:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_t_lv_01_valid_weekday_submission_reserves_quota_and_stores_file(): void
    {
        $employee = User::factory()->employee()->create();
        Sanctum::actingAs($employee);

        $file = UploadedFile::fake()->create('surat-cuti.pdf', 100, 'application/pdf');

        $response = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-09', // Monday
            'end_date' => '2026-11-11',   // Wednesday
            'reason' => 'Acara keluarga penting',
            'attachment' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.leave_request.status', 'pending')
            ->assertJsonPath('data.leave_request.total_days', 3)
            ->assertJsonPath('data.quota.pending_days', 3)
            ->assertJsonPath('data.quota.used_days', 0)
            ->assertJsonPath('data.quota.available_days', 9);

        $files = Storage::disk('private_attachments')->allFiles();
        $this->assertCount(1, $files);

        $this->assertDatabaseHas('leave_audit_logs', [
            'leave_request_id' => $response->json('data.leave_request.id'),
            'actor_id' => $employee->id,
            'action' => AuditAction::CREATED->value,
            'to_status' => 'pending',
        ]);
    }

    public function test_t_lv_02_weekend_only_request_is_rejected_with_422(): void
    {
        $employee = User::factory()->employee()->create();
        Sanctum::actingAs($employee);

        $response = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-07', // Saturday
            'end_date' => '2026-11-08',   // Sunday
            'reason' => 'Libur akhir pekan',
            'attachment' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'ZERO_WORKING_DAYS');
    }

    public function test_t_lv_03_cross_year_request_is_rejected_with_422(): void
    {
        $employee = User::factory()->employee()->create();
        Sanctum::actingAs($employee);

        $response = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-12-30',
            'end_date' => '2027-01-03',
            'reason' => 'Cuti akhir tahun',
            'attachment' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'CROSS_YEAR_NOT_ALLOWED');
    }

    public function test_t_lv_04_exceeding_quota_returns_422_and_cleans_up_orphan_file(): void
    {
        $employee = User::factory()->employee()->create();
        LeaveQuota::query()->create([
            'user_id' => $employee->id,
            'year' => 2026,
            'annual_limit' => 12,
            'used_days' => 10,
            'pending_days' => 0,
        ]);
        Sanctum::actingAs($employee);

        // Mon-Thu = 4 working days > 2 available days
        $response = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-12',
            'reason' => 'Cuti melebihi sisa kuota',
            'attachment' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'QUOTA_EXCEEDED');

        // Orphan file MUST be cleaned up!
        $this->assertCount(0, Storage::disk('private_attachments')->allFiles());

        $quota = LeaveQuota::query()->where('user_id', $employee->id)->where('year', 2026)->firstOrFail();
        $this->assertSame(10, $quota->used_days);
        $this->assertSame(0, $quota->pending_days);
    }

    public function test_t_lv_05_overlapping_dates_return_409_and_clean_up_orphan_file(): void
    {
        $employee = User::factory()->employee()->create();
        Sanctum::actingAs($employee);

        $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-11',
            'reason' => 'Pengajuan pertama',
            'attachment' => UploadedFile::fake()->create('first.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $overlapResponse = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-13',
            'reason' => 'Pengajuan beririsan',
            'attachment' => UploadedFile::fake()->create('second.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $overlapResponse->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'DATE_OVERLAP');

        // Only the first file remains in storage.
        $this->assertCount(1, Storage::disk('private_attachments')->allFiles());
    }

    public function test_t_lv_06_invalid_or_missing_attachment_returns_422(): void
    {
        $employee = User::factory()->employee()->create();
        Sanctum::actingAs($employee);

        $missingFile = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-10',
            'reason' => 'Tanpa file lampiran',
        ], ['Accept' => 'application/json']);

        $missingFile->assertUnprocessable()
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');

        $invalidExt = $this->post('/api/v1/leave-requests', [
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-10',
            'reason' => 'File tidak valid',
            'attachment' => UploadedFile::fake()->create('malware.exe', 20, 'application/octet-stream'),
        ], ['Accept' => 'application/json']);

        $invalidExt->assertUnprocessable()
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');
    }
}
