<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SentraTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_workspace_bookmark_points_to_live_view_and_retired_endpoints_are_gone(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->get('/workspace')->assertRedirect('/nvr');
        $this->get('/nvr')->assertOk()->assertSee('TECHNOLIFE')->assertSee('Pengaturan')->assertDontSee('/workspace');
        $this->get('/nvr/settings')->assertRedirect('/settings');
        $this->get('/users')->assertRedirect('/settings/users');
        foreach (['/api/public-camera/status', '/public-camera/semarang-thamrin/player', '/media/street.mp4', '/api/storage', '/archives/00000000-0000-4000-8000-000000000001/video'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->postJson('/api/incidents', [])->assertNotFound();
        $this->postJson('/api/storage/run', [])->assertNotFound();
        $this->postJson('/api/storage/00000000-0000-4000-8000-000000000001/restore-test', [])->assertNotFound();
        foreach (['/api/policy', '/api/settings', '/api/camera-setup', '/api/storage'] as $url) {
            $this->putJson($url, [])->assertNotFound();
        }
        foreach (['/settings', '/settings/users'] as $url) {
            $this->get($url)->assertOk()->assertSee('Pengaturan')->assertSee('Perangkat NVR')->assertDontSee('Arsip playback');
        }
    }

    public function test_initial_setup_creates_one_hashed_account_and_logout_protects_workspace(): void
    {
        $this->get('/setup')->assertOk();
        $password = 'Testing-Only-12345';
        $this->post('/setup', ['name' => 'Test Operator', 'email' => 'operator@example.test', 'password' => $password, 'password_confirmation' => $password])->assertRedirect('/login')->assertSessionHas('status');
        $user = User::first();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('Akun administrator berhasil dibuat.');
        $this->post('/login', ['email' => 'operator@example.test', 'password' => $password])->assertRedirect('/nvr');
        $this->assertAuthenticated();
        $this->get('/nvr')->assertOk()->assertSee('Pantauan langsung')->assertSee('Test Operator');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/setup', ['name' => 'Other'])->assertRedirect('/login');
        $this->get('/setup')->assertRedirect('/login');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_setup_is_local_and_rejects_short_password(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.5'])->get('/setup')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->post('/setup', ['name' => 'Test', 'email' => 'test@example.test', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_rejects_wrong_password_and_accepts_valid_password(): void
    {
        User::factory()->create(['email' => 'login@example.test', 'password' => Hash::make('Correct-test-12345')]);
        $this->post('/login', ['email' => 'login@example.test', 'password' => 'incorrect'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'login@example.test', 'password' => 'Correct-test-12345'])->assertRedirect('/nvr');
        $this->assertAuthenticated();
    }
}
