<?php

namespace Tests\Feature;

use App\Models\SecurityAuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionSecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_guest_request_redirects_to_login_with_audit_entry(): void
    {
        $response = $this->get(route('admin.people.index'));

        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('security_audit_logs', [
            'event_type' => 'unauthenticated_access',
            'route_name' => 'admin.people.index',
        ]);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Your session has expired.');
    }

    public function test_logout_returns_to_login_and_records_the_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseHas('security_audit_logs', [
            'user_id' => $user->id,
            'event_type' => 'logout',
        ]);
    }

    public function test_failed_login_is_audited_with_a_masked_email_only(): void
    {
        $user = User::factory()->create(['email' => 'ministry.staff@example.test']);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'incorrect-password']);

        $entry = SecurityAuditLog::where('event_type', 'login_failed')->sole();
        $this->assertStringContainsString('@example.test', $entry->account_hint);
        $this->assertNotSame($user->email, $entry->account_hint);
    }

    public function test_successful_login_is_audited(): void
    {
        $user = User::factory()->create();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('security_audit_logs', [
            'user_id' => $user->id,
            'event_type' => 'login_succeeded',
        ]);
    }

    public function test_application_error_audit_has_a_reference_but_no_raw_message(): void
    {
        report(new \RuntimeException('sensitive detail must not be stored in the audit table'));

        $entry = SecurityAuditLog::where('event_type', 'application_error')->sole();
        $this->assertSame('RuntimeException', data_get($entry->details, 'exception_type'));
        $this->assertNotEmpty(data_get($entry->details, 'reference'));
        $this->assertStringNotContainsString('sensitive detail', json_encode($entry->toArray()));
    }

    public function test_access_denial_is_logged_and_security_activity_is_visible_to_super_admin(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.people.index'))->assertForbidden();
        $this->assertDatabaseHas('security_audit_logs', ['event_type' => 'access_denied']);

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Super Administrator');
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Security activity')->assertSee('Access Denied');
    }

    public function test_staff_sessions_use_the_extended_eight_hour_idle_window(): void
    {
        $this->assertSame(480, (int) config('session.lifetime'));
        $this->assertFalse((bool) config('session.expire_on_close'));
    }
}
