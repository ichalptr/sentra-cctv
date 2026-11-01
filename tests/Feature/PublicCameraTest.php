<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PublicCameraTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_returns_401_for_guests_without_contacting_source(): void
    {
        Http::preventStrayRequests();

        $this->getJson('/api/public-camera/status')->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_status_uses_fixed_source_and_caches_repeated_checks(): void
    {
        $this->actingAs(User::factory()->create());
        config(['public-camera.playlist_url' => 'https://example.test/live.m3u8']);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/live.m3u8' => Http::response("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:100\n#EXTINF:2,\nsegment.ts\n")]);

        $this->getJson('/api/public-camera/status?url=http://127.0.0.1/private')->assertOk()->assertJsonPath('status', 'available')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/public-camera/status')->assertOk()->assertJsonPath('status', 'available');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://example.test/live.m3u8');
    }

    public function test_status_reports_unavailable_for_failed_or_non_live_responses(): void
    {
        $this->actingAs(User::factory()->create());
        config(['public-camera.playlist_url' => 'https://example.test/live.m3u8']);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/live.m3u8' => Http::sequence()
            ->push('Unavailable', 503)
            ->push('<html>Error</html>')
            ->push("#EXTM3U\n#EXTINF:2,\n#EXT-X-MEDIA-SEQUENCE:1\n#EXT-X-ENDLIST")
            ->push("#EXTM3U\n#EXTINF:2,\nsegment.ts")]);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            Cache::flush();

            $this->getJson('/api/public-camera/status')->assertOk()->assertJsonPath('status', 'unavailable');
        }
        Http::assertSentCount(4);
    }

    public function test_status_handles_connection_failure_without_exposing_error_details(): void
    {
        $this->actingAs(User::factory()->create());
        config(['public-camera.playlist_url' => 'https://example.test/live.m3u8']);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/live.m3u8' => Http::failedConnection()]);

        $this->getJson('/api/public-camera/status')->assertOk()->assertJsonPath('status', 'unavailable')->assertJsonMissingPath('exception');

        Http::assertSentCount(1);
    }

    public function test_status_detects_stale_playlist_and_recovers_when_sequence_advances(): void
    {
        $this->actingAs(User::factory()->create());
        $this->freezeTime();
        config(['public-camera.playlist_url' => 'https://example.test/live.m3u8']);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/live.m3u8' => Http::sequence()
            ->push("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:100\n#EXTINF:2,\nsegment.ts\n")
            ->push("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:100\n#EXTINF:2,\nsegment.ts\n")
            ->push("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:101\n#EXTINF:2,\nsegment.ts\n")]);

        $this->getJson('/api/public-camera/status')->assertOk()->assertJsonPath('status', 'available');
        $this->travel(31)->seconds();
        $this->getJson('/api/public-camera/status')->assertOk()->assertJsonPath('status', 'stale');
        $this->travel(6)->seconds();
        $this->getJson('/api/public-camera/status')->assertOk()->assertJsonPath('status', 'available');

        Http::assertSentCount(3);
    }

    public function test_disabled_pilot_returns_404_and_does_not_replace_existing_recordings(): void
    {
        $this->actingAs(User::factory()->create());
        Http::preventStrayRequests();
        config(['public-camera.enabled' => false]);

        $this->getJson('/api/public-camera/status')->assertNotFound();
        $this->get('/')->assertOk()->assertViewHas('boot', fn ($boot) => $boot['publicCamera'] === null && count($boot['records']) === 3);

        Http::assertNothingSent();
    }

    public function test_live_source_is_separate_from_archives_and_rejects_unrecorded_clip_references(): void
    {
        $this->actingAs(User::factory()->create());
        Http::preventStrayRequests();

        $this->get('/')->assertOk()->assertViewHas('boot', fn ($boot) => $boot['publicCamera']['name'] === 'Thamrin Pandanaran 360'
            && count($boot['records']) === 3
            && count($boot['cameras']) === 4
        );
        $this->postJson('/api/incidents', [
            'title' => 'Unrecorded live clip', 'camera' => 'Thamrin Pandanaran 360',
            'date' => '2026-10-16', 'record' => 'PUBLIC-01',
            'clip' => ['cameraId' => 'PUBLIC-01', 'second' => 5],
        ])->assertUnprocessable()->assertJsonValidationErrors('camera');

        $this->assertDatabaseCount('incidents', 0);
        Http::assertNothingSent();
    }

    #[TestWith(['2026-11-01T06:44:50Z', 10, true, 'available'])]
    #[TestWith(['2026-11-01T06:41:01Z', 239, true, 'available'])]
    #[TestWith(['2026-11-01T06:41:00Z', 240, false, 'stale'])]
    #[TestWith(['2026-11-01T06:50:00Z', null, null, 'available'])]
    #[TestWith(['invalid-timestamp', null, null, 'available'])]
    #[TestWith([null, null, null, 'available'])]
    public function test_status_reports_segment_age_without_claiming_unmeasured_latency(?string $timestamp, ?int $age, ?bool $withinTolerance, string $status): void
    {
        $this->actingAs(User::factory()->create());
        $this->travelTo(new \DateTimeImmutable('2026-11-01T06:45:00Z'));
        config(['public-camera.playlist_url' => 'https://example.test/age.m3u8']);
        Http::preventStrayRequests();
        $dateTag = $timestamp === null ? '' : '#EXT-X-PROGRAM-DATE-TIME:'.$timestamp."\n";
        Http::fake(['https://example.test/age.m3u8' => Http::response("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:100\n".$dateTag."#EXTINF:2,\nsegment.mp4\n")]);

        $this->getJson('/api/public-camera/status')->assertOk()
            ->assertJsonPath('ageSeconds', $age)
            ->assertJsonPath('withinTolerance', $withinTolerance)
            ->assertJsonPath('maxAgeSeconds', 240)
            ->assertJsonPath('status', $status);

        Http::assertSentCount(1);
    }

    public function test_additional_camera_uses_its_own_configured_playlist(): void
    {
        $this->actingAs(User::factory()->create());
        config(['public-camera.additional' => [[
            'id' => 'extra-source', 'name' => 'Another source',
            'stream_url' => 'https://example.test/extra/index.m3u8',
            'playlist_url' => 'https://example.test/extra/media.m3u8',
        ]]]);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/extra/media.m3u8' => Http::response("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:1\n#EXTINF:2,\nsegment.mp4\n")]);

        $this->getJson('/api/public-camera/status?camera=extra-source')->assertOk()->assertJsonPath('status', 'available');
        $this->get('/public-camera/extra-source/player')->assertOk()
            ->assertViewHas('camera', fn (array $camera): bool => $camera['stream_url'] === 'https://example.test/extra/index.m3u8');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://example.test/extra/media.m3u8');
    }

    public function test_player_requires_login_and_individual_camera_permission(): void
    {
        Http::preventStrayRequests();
        $this->get('/public-camera/semarang-thamrin/player')->assertRedirect('/login');

        $user = User::factory()->create(['role' => 'manager', 'camera_permissions' => ['public:semarang-bangkong']]);
        $this->actingAs($user)->get('/public-camera/semarang-thamrin/player')->assertForbidden();
        $this->getJson('/api/public-camera/status?camera=semarang-thamrin')->assertForbidden();
        $this->get('/public-camera/semarang-bangkong/player')->assertOk()->assertSee('Simpang Bangkong')
            ->assertViewHas('camera', fn (array $camera): bool => $camera['id'] === 'semarang-bangkong');
        $this->get('/')->assertOk()->assertViewHas('boot', fn (array $boot): bool => array_column($boot['publicCameras'], 'id') === ['semarang-bangkong']);

        Http::assertNothingSent();
    }

    public function test_unknown_camera_ids_and_disabled_players_do_not_contact_sources(): void
    {
        $this->actingAs(User::factory()->create());
        Http::preventStrayRequests();

        $this->getJson('/api/public-camera/status?camera=unknown')->assertNotFound();
        $this->getJson('/api/public-camera/status?camera[]=semarang-thamrin')->assertNotFound();
        $this->get('/public-camera/unknown/player')->assertNotFound();
        config(['public-camera.enabled' => false]);
        $this->get('/public-camera/semarang-thamrin/player')->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_denpasar_permissions_do_not_grant_replacement_cameras(): void
    {
        $user = User::factory()->create(['role' => 'hrd', 'camera_permissions' => ['public:gunung-agung']]);
        Http::preventStrayRequests();

        $this->actingAs($user)->get('/')->assertOk()->assertViewHas('boot', fn (array $boot): bool => $boot['publicCameras'] === []);
        $this->get('/public-camera/semarang-thamrin/player')->assertForbidden();
        $this->getJson('/api/public-camera/status?camera=semarang-thamrin')->assertForbidden();

        Http::assertNothingSent();
    }
}
