<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_auth_01_register_cannot_inject_admin_role(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'employee')
            ->assertJsonStructure(['data' => ['user', 'token_type', 'access_token']]);

        $user = User::query()->where('email', 'john@example.com')->firstOrFail();
        $this->assertSame(UserRole::EMPLOYEE, $user->role);

        $currentYear = CarbonImmutable::now(config('leave.timezone', 'Asia/Jakarta'))->year;
        $this->assertDatabaseHas('leave_quotas', [
            'user_id' => $user->id,
            'year' => $currentYear,
            'annual_limit' => 12,
            'pending_days' => 0,
            'used_days' => 0,
        ]);
    }

    public function test_t_auth_02_conventional_login_succeeds(): void
    {
        User::factory()->create([
            'email' => 'employee@example.com',
            'password' => 'secret123',
            'role' => UserRole::EMPLOYEE,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'employee@example.com',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'employee@example.com');
    }

    public function test_t_auth_03_protected_endpoint_without_token_returns_401(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');
    }

    public function test_t_auth_04_employee_cannot_access_admin_endpoint(): void
    {
        $employee = User::factory()->employee()->create();
        Sanctum::actingAs($employee);

        $this->getJson('/api/v1/admin/leave-requests')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'FORBIDDEN');
    }

    public function test_t_auth_05_anti_idor_on_leave_request_detail(): void
    {
        $employeeA = User::factory()->employee()->create();
        $employeeB = User::factory()->employee()->create();

        $leaveRequest = LeaveRequest::query()->create([
            'user_id' => $employeeA->id,
            'quota_year' => 2026,
            'start_date' => '2026-12-28',
            'end_date' => '2026-12-29',
            'total_days' => 2,
            'reason' => 'Family event',
            'attachment_path' => 'sample.pdf',
            'attachment_original_name' => 'sample.pdf',
            'attachment_mime' => 'application/pdf',
            'attachment_size' => 1024,
        ]);

        Sanctum::actingAs($employeeB);

        $this->getJson("/api/v1/leave-requests/{$leaveRequest->id}")
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'FORBIDDEN');
    }

    public function test_t_auth_06_anti_idor_on_attachment_download(): void
    {
        Storage::fake('private_attachments');
        Storage::disk('private_attachments')->put('secret-file.pdf', '%PDF-1.4 fake');

        $employeeA = User::factory()->employee()->create();
        $employeeB = User::factory()->employee()->create();

        $leaveRequest = LeaveRequest::query()->create([
            'user_id' => $employeeA->id,
            'quota_year' => 2026,
            'start_date' => '2026-12-28',
            'end_date' => '2026-12-29',
            'total_days' => 2,
            'reason' => 'Medical checkup',
            'attachment_path' => 'secret-file.pdf',
            'attachment_original_name' => 'medical.pdf',
            'attachment_mime' => 'application/pdf',
            'attachment_size' => 1024,
        ]);

        Sanctum::actingAs($employeeB);

        $this->get("/api/v1/leave-requests/{$leaveRequest->id}/attachment", ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'FORBIDDEN');
    }

    public function test_oauth_callback_auto_registers_new_employee(): void
    {
        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->shouldReceive('getId')->andReturn('google-12345');
        $providerUser->shouldReceive('getName')->andReturn('OAuth User');
        $providerUser->shouldReceive('getNickname')->andReturn(null);
        $providerUser->shouldReceive('getEmail')->andReturn('oauth.new@example.com');
        $providerUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');
        $providerUser->shouldReceive('getRaw')->andReturn(['email_verified' => true]);

        $driver = Mockery::mock();
        $driver->shouldReceive('stateless')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($providerUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $response = $this->getJson('/api/v1/auth/oauth/google/callback');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.role', 'employee');

        $user = User::query()->where('email', 'oauth.new@example.com')->firstOrFail();
        $this->assertNull($user->password);
        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-12345',
        ]);
        $this->assertTrue(LeaveQuota::query()->where('user_id', $user->id)->exists());
    }

    public function test_oauth_callback_links_existing_verified_account(): void
    {
        $existingUser = User::factory()->employee()->create([
            'email' => 'linked@example.com',
        ]);

        $providerUser = Mockery::mock(SocialiteUser::class);
        $providerUser->shouldReceive('getId')->andReturn('gh-999');
        $providerUser->shouldReceive('getName')->andReturn('Linked User');
        $providerUser->shouldReceive('getNickname')->andReturn('linked');
        $providerUser->shouldReceive('getEmail')->andReturn('linked@example.com');
        $providerUser->shouldReceive('getAvatar')->andReturn('https://example.com/gh.png');
        $providerUser->shouldReceive('getRaw')->andReturn(['verified' => true]);

        $driver = Mockery::mock();
        $driver->shouldReceive('stateless')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($providerUser);

        Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

        $response = $this->getJson('/api/v1/auth/oauth/github/callback');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $existingUser->id);

        $this->assertSame(1, User::query()->where('email', 'linked@example.com')->count());
        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $existingUser->id,
            'provider' => 'github',
            'provider_user_id' => 'gh-999',
        ]);
    }
}
