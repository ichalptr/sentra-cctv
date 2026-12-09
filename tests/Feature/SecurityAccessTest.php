<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NvrRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function restrictedRoles(): array
    {
        return ['Manager' => ['manager'], 'HRD' => ['hrd']];
    }

    #[DataProvider('restrictedRoles')]
    public function test_restricted_roles_cannot_manage_users_or_configuration(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        $this->get('/users')->assertForbidden();
        $this->postJson('/users', [])->assertForbidden();
        $this->patchJson('/users/'.$user->id, ['role' => 'admin'])->assertForbidden();
        foreach (['/settings', '/settings/users'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertSame($role, $user->fresh()->role);
        $this->assertDatabaseHas('security_audit_logs', ['user_id' => $user->id, 'action' => 'access.denied']);
    }

    public function test_recording_permission_is_required_for_the_page(): void
    {
        $user = User::factory()->create(['role' => 'hrd', 'camera_permissions' => ['CAM-01'], 'can_view_recordings' => false]);
        $this->actingAs($user)->get('/nvr/playback')->assertForbidden();
    }

    public function test_disabled_account_cannot_log_in_or_keep_using_a_session(): void
    {
        $user = User::factory()->create(['is_active' => false, 'password' => Hash::make('Disabled-Test-12345')]);

        $this->post('/login', ['email' => $user->email, 'password' => 'Disabled-Test-12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($user)->getJson('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertUnauthorized();
        $this->assertGuest();
        $this->assertDatabaseHas('security_audit_logs', ['action' => 'session.revoked', 'user_id' => $user->id]);
    }

    public function test_admin_can_create_scoped_user_without_storing_plaintext_password(): void
    {
        $admin = User::factory()->create();
        $data = $this->accountData();

        $this->actingAs($admin)->post('/users', $data + ['remember_token' => 'unexpected'])->assertRedirect('/settings/users');

        $user = User::where('email', $data['email'])->firstOrFail();
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->assertSame(['nvr-244-d1'], $user->camera_permissions);
        $this->assertSame('hrd', $user->role);
        $this->assertNull($user->remember_token);
        $this->assertDatabaseHas('security_audit_logs', ['action' => 'user.created', 'target' => (string) $user->id]);
        $this->assertStringNotContainsString($data['password'], DB::table('security_audit_logs')->get()->toJson());
    }

    public function test_edit_preserves_access_to_a_channel_hidden_while_its_nvr_is_offline(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create(['role' => 'manager', 'camera_permissions' => ['nvr-244-d3']]);
        $data = array_replace($this->accountData(), ['email' => $user->email]);
        $this->actingAs($admin)->patch('/users/'.$user->id, $data)->assertRedirect('/settings/users');
        $this->assertEqualsCanonicalizing(['nvr-244-d1', 'nvr-244-d3'], $user->fresh()->camera_permissions);
    }

    public function test_default_seed_leaves_setup_available(): void
    {
        $this->seed();
        $this->assertDatabaseCount('users', 0);
        $this->get('/setup')->assertOk();
    }

    public static function invalidAccounts(): array
    {
        return [
            'unknown role' => ['role', 'superadmin'],
            'unknown camera' => ['camera_permissions', ['CAM-UNKNOWN']],
            'short password' => ['password', 'short'],
            'invalid active flag' => ['is_active', 'yes'],
        ];
    }

    #[DataProvider('invalidAccounts')]
    public function test_invalid_account_permissions_are_rejected(string $field, mixed $value): void
    {
        $admin = User::factory()->create();
        $data = array_replace($this->accountData(), [$field => $value]);
        $error = $field === 'camera_permissions' ? 'camera_permissions.0' : $field;

        $this->actingAs($admin)->postJson('/users', $data)->assertUnprocessable()->assertJsonValidationErrors($error);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_access_update_revokes_sessions_and_preserves_password_when_blank(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create(['role' => 'manager']);
        $hash = $user->password;
        DB::table('sessions')->insert(['id' => 'target-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $data = array_replace($this->accountData(), ['email' => $user->email, 'is_active' => false, 'password' => '', 'password_confirmation' => '']);

        $this->actingAs($admin)->patch('/users/'.$user->id, $data)->assertRedirect('/settings/users');

        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_admin_cannot_demote_or_disable_self(): void
    {
        $admin = User::factory()->create();
        $data = array_replace($this->accountData(), ['email' => $admin->email]);

        $this->actingAs($admin)->patchJson('/users/'.$admin->id, $data)->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertTrue($admin->fresh()->isAdministrator());
    }

    public function test_user_management_escapes_names_and_sets_security_headers(): void
    {
        $admin = User::factory()->create(['name' => '<script>alert("name")</script>']);

        $this->actingAs($admin)->get('/settings/users')->assertOk()
            ->assertSee($admin->name)->assertDontSee($admin->name, false)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_login_attempts_are_throttled(): void
    {
        $this->freezeTime();
        User::factory()->create(['email' => 'throttle@example.test']);

        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => 'throttle@example.test', 'password' => 'wrong'])->assertRedirect();
        }
        $this->post('/login', ['email' => 'throttle@example.test', 'password' => 'wrong'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_self_password_change_ends_current_session(): void
    {
        $admin = User::factory()->create();
        $data = array_replace($this->accountData(), ['email' => $admin->email, 'role' => 'admin']);

        $this->actingAs($admin)->patch('/users/'.$admin->id, $data)->assertRedirect('/login');

        $this->assertGuest();
        $this->assertTrue(Hash::check($data['password'], $admin->fresh()->password));
    }

    public function test_state_changes_require_csrf_outside_the_test_bypass(): void
    {
        $admin = User::factory()->create();
        $this->app->instance('env', 'local');

        $this->actingAs($admin)->postJson('/users', $this->accountData())->assertStatus(419);

        $this->assertDatabaseCount('users', 1);
    }

    private function accountData(): array
    {
        app(NvrRegistry::class)->save('nvr-244', [
            'name' => 'Pintu masuk', 'username' => 'viewer', 'password' => 'Test-only-password',
            'channels' => [1], 'enabled' => true,
        ]);

        return ['name' => 'HRD test', 'email' => 'hrd@example.test', 'password' => 'Test-Only-Password-123', 'password_confirmation' => 'Test-Only-Password-123', 'role' => 'hrd', 'is_active' => true, 'can_view_recordings' => false, 'camera_permissions' => ['nvr-244-d1']];
    }
}
