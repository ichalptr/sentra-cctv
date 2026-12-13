<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NvrClipEncoder;
use App\Support\NvrRecordedFiles;
use App\Support\NvrRecordingIndex;
use App\Support\NvrRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class NvrIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function configuration(array $overrides = []): array
    {
        return array_replace(['name' => 'Lobi', 'http_port' => 80, 'rtsp_port' => 554,
            'username' => 'viewer', 'password' => 'Test-only@Password:123', 'enabled' => true, 'channels' => [1, 2]], $overrides);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    public function test_guests_cannot_view_configuration_or_streams(): void
    {
        Http::preventStrayRequests();
        $this->get('/nvr')->assertRedirect('/login');
        $this->get('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertUnauthorized();
        $this->putJson('/nvr/nvr-244', $this->configuration())->assertUnauthorized();
        $this->deleteJson('/nvr/nvr-244')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_monitor_and_playback_use_separate_authorized_surfaces(): void
    {
        $user = User::factory()->create(['role' => 'manager', 'camera_permissions' => ['CAM-01'], 'can_view_recordings' => false]);
        $this->actingAs($user)->get('/')->assertOk()->assertSee('Pantauan langsung')->assertDontSee('Password NVR');
        $this->get('/nvr/playback')->assertForbidden();
        $this->get('/settings')->assertForbidden();

        $user->can_view_recordings = true;
        $user->save();
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration());
        $user->camera_permissions = ['nvr-244-d1'];
        $user->save();
        $this->travelTo(new \DateTimeImmutable('2026-11-30T10:00:00+07:00'));
        $this->fakeIndex();
        $this->get('/nvr/playback')->assertOk()->assertSee('06/11/2026 17:23:47')->assertDontSee('<select', false)->assertSee('Lobi · D1')->assertDontSee('Lobi · D2')->assertDontSee('playback.asp');
        Http::assertSent(fn ($request) => str_contains($request->body(), '<endTime>2026-11-06T17:23:46Z</endTime>'));
        $this->get('/nvr/playback?camera=nvr-244-d2&start=2026-11-06T17:23:47')->assertNotFound();
        $page = $this->get('/nvr/playback?camera=nvr-244-d1&start=2026-11-06T17:23:47')->assertOk()->assertSee('recording-player');
        $url = $page->viewData('url');
        Http::fake(['127.0.0.1:8898/*' => Http::response("#EXTM3U\nsegment.mp4")]);
        $this->get(preg_replace('~/[a-f0-9]{16}/index~', '/0000000000000000/index', $url))->assertNotFound();
        $this->assertDatabaseHas('security_audit_logs', ['user_id' => $user->id, 'action' => 'playback.requested', 'target' => 'nvr-244-d1 2026-11-06 10:23:47 UTC']);
        $this->get($url)->assertOk()->assertSee('segment.mp4');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/rec-nvr-244-d1-20261106T172347Z-20261106T172847Z-'));
        $user->can_view_recordings = false;
        $user->save();
        $this->get(str_replace('index.m3u8', 'segment.mp4', $url))->assertForbidden();
        $this->actingAs($this->admin());
        $this->get('/settings')->assertOk()->assertSee('Pilih semua kamera')->assertSee('Reset konfigurasi');
    }

    private function fakeIndex(string $wireStart = '2026-11-06T17:23:47Z', int $channel = 1): void
    {
        $item = '<matchList><searchMatchItem><trackID>'.$channel.'01</trackID><timeSpan><startTime>'.$wireStart.'</startTime></timeSpan></searchMatchItem></matchList>';
        Http::preventStrayRequests();
        Http::fake(['*/ISAPI/ContentMgmt/search' => Http::sequence()
            ->push('', 401, ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'])
            ->push('<CMSearchResult xmlns="urn:test"><responseStatusStrg>MORE</responseStatusStrg><numOfMatches>53</numOfMatches>'.$item.'</CMSearchResult>')
            ->push('', 401, ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'])
            ->push('<CMSearchResult><responseStatusStrg>NO MATCHES</responseStatusStrg><numOfMatches>0</numOfMatches></CMSearchResult>')]);
    }

    public function test_empty_index_and_permission_failure_do_not_offer_invented_dates(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration());
        Http::preventStrayRequests();
        Http::fake(['*/ISAPI/ContentMgmt/search' => Http::sequence()
            ->push('', 401, ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'])
            ->push('<CMSearchResult><responseStatusStrg>NO MATCHES</responseStatusStrg><numOfMatches>0</numOfMatches></CMSearchResult>')
            ->push('', 401, ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'])
            ->push('', 403)]);
        $this->actingAs($this->admin())->get('/nvr/playback?camera=nvr-244-d1')
            ->assertOk()->assertSee('Tidak ada rekaman')->assertDontSee('recording-position');
        $this->get('/nvr/playback?camera=nvr-244-d2')->assertOk()->assertSee('akses pencarian rekaman')->assertDontSee('recording-position');
    }

    public function test_oldest_timestamp_is_the_default_and_older_bookmark_is_rejected(): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $this->fakeIndex();
        $this->actingAs($this->admin())->get('/nvr/playback?camera=nvr-244-d1&start=2026-11-06T17:23:46')
            ->assertOk()->assertSee('di luar periode')->assertSee('value="2026-11-06"', false)->assertViewHas('url', null);
    }

    public function test_unadjusted_nvr_preserves_utc_index_and_rtsp_time_across_midnight(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-30T10:00:00+07:00'));
        app(NvrRegistry::class)->save('nvr-254', $this->configuration());
        $this->fakeIndex();
        $page = $this->actingAs($this->admin())->get('/nvr/playback?camera=nvr-254-d1&start=2026-11-07T00:23:47');
        $page->assertOk()->assertSee('07/11/2026 00:23:47 WIB')->assertSee('recording-player');
        Http::fake(['127.0.0.1:8898/*' => Http::response("#EXTM3U\nsegment.mp4")]);
        $this->get($page->viewData('url'))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), '/rec-nvr-254-d1-20261106T172347Z-20261106T172847Z-'));
    }

    public function test_daily_timeline_delivers_adjacent_authorized_segments_until_midnight(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-30T10:00:00+07:00'));
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $this->fakeIndex();
        $this->actingAs($this->admin());
        $page = '/nvr/playback?camera=nvr-244-d1&date=2026-11-06';
        $this->get($page)->assertOk()->assertSee('Tanggal rekaman')->assertSee('Timeline rekaman')->assertSee('17:23:47 WIB');

        $first = $this->getJson($page.'&start=2026-11-06T23:53:00')->assertOk()->json();
        $last = $this->getJson($page.'&start=2026-11-06T23:58:00')->assertOk()->json();
        $this->assertSame(300, $first['end'] - $first['start']);
        $this->assertSame($first['end'], $last['start']);
        $this->assertSame(120, $last['end'] - $last['start']);
        $this->getJson($page.'&start=2026-11-07T00:00:00')->assertUnprocessable();
        $this->getJson($page.'&start=2026-11-06T17:23:46')->assertUnprocessable();
    }

    public function test_shared_camera_labels_preserve_gateway_config_and_follow_camera_permissions(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration(['channels' => [1, 2]]));
        $registry->save('nvr-251', $this->configuration(['name' => 'Atas']));
        $gateway = $registry->gatewayConfiguration();
        $this->actingAs($this->admin())->put('/settings/nvr/nvr-244/labels', ['labels' => [
            1 => ['name' => 'Pintu masuk', 'area' => '  Resto   Kals  '],
            2 => ['name' => 'Gudang arsip', 'area' => 'Area privat'],
        ]])->assertRedirect();
        $this->put('/settings/nvr/nvr-251/labels', ['labels' => [1 => ['name' => 'Kasir', 'area' => 'Resto Kals']]])->assertRedirect();
        $this->get('/settings')->assertOk()->assertSee('Label kamera');
        $this->get('/settings/cameras')->assertOk()->assertSee('Simpan nama dan area');
        $this->get('/settings/cameras?nvr=nvr-244')->assertOk()->assertSee('value="Pintu masuk"', false)
            ->assertSee('Gudang arsip')->assertSee('labels[16][area]', false)->assertDontSee('labels[17][name]', false);
        $this->get('/settings/cameras?nvr=nvr-150')->assertOk()->assertSee('labels[32][name]', false);
        $this->get('/settings/cameras?nvr=unknown')->assertNotFound();
        $this->assertSame($gateway, $registry->gatewayConfiguration());
        $user = User::factory()->create(['role' => 'hrd', 'is_active' => true, 'camera_permissions' => ['nvr-244-d1', 'nvr-251-d1'], 'can_view_recordings' => true]);
        $this->actingAs($user)->get('/nvr')->assertOk()->assertSee('area:Resto Kals')->assertSee('Pintu masuk')
            ->assertSee('Kasir')->assertDontSee('Area privat')->assertDontSee('Gudang arsip')->assertDontSee('Tampilan saya');
        $this->travelTo(new \DateTimeImmutable('2026-11-30T10:00:00+07:00'));
        $this->fakeIndex();
        $this->get('/nvr/playback?camera=nvr-244-d1')->assertOk()->assertSee('Pintu masuk · Resto Kals · Lobi · D1')->assertDontSee('Gudang arsip')->assertDontSee('Edit label');
        $this->get('/settings/cameras')->assertForbidden();
        $this->put('/settings/nvr/nvr-244/labels', ['labels' => [1 => ['name' => 'X', 'area' => 'Y']]])->assertForbidden();
    }

    public function test_d4_preview_and_area_shortcut_use_the_saved_camera_identity(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration(['channels' => [7, 4]]));
        $registry->save('nvr-251', $this->configuration(['channels' => [4]]));
        $this->actingAs($this->admin())->put('/settings/nvr/nvr-244/labels', ['labels' => [4 => ['name' => 'Pintu', 'area' => 'Basement']]])->assertRedirect();
        $this->get('/settings/cameras?nvr=nvr-244')->assertOk()->assertSee('data-label-channel="4" data-preview-url="'.route('nvr.stream', ['nvr' => 'nvr-244', 'channel' => 4, 'profile' => 'sub', 'file' => 'index.m3u8']).'"', false)
            ->assertSee('data-label-channel="3" data-preview-url=""', false);
        $wall = $this->get('/nvr')->assertOk()->assertSee('value="area:Basement"', false);
        $channels = collect($wall->viewData('channels'))->keyBy('id');
        $this->assertSame('Pintu', $channels['nvr-244-d4']['alias']);
        $this->assertSame('', $channels['nvr-251-d4']['alias']);
        $this->assertSame('', $channels['nvr-244-d7']['alias']);
        $this->assertStringContainsString('/nvr-stream/nvr-244/4/sub/', $channels['nvr-244-d4']['url']);
        $change = ['area' => 'Basement', 'nvr' => 'nvr-244'];
        $this->put('/settings/cameras/area-button', $change + ['visible' => 0])->assertRedirect();
        $wall = $this->get('/nvr')->assertOk()->assertDontSee('value="area:Basement"', false);
        $this->assertSame('Basement', collect($wall->viewData('channels'))->firstWhere('id', 'nvr-244-d4')['area']);
        $this->put('/settings/cameras/area-button', $change + ['visible' => 1])->assertRedirect();
        $this->get('/nvr')->assertSee('value="area:Basement"', false);
        $this->actingAs(User::factory()->create(['role' => 'hrd', 'is_active' => true]))
            ->put('/settings/cameras/area-button', $change + ['visible' => 0])->assertForbidden();
    }

    public function test_camera_label_validation_and_clearing_do_not_change_other_channels(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-150', $this->configuration(['channels' => [1, 32]]));
        $row = ['name' => 'Pintu', 'area' => 'Lantai 2'];
        $this->actingAs($this->admin())->putJson('/settings/nvr/nvr-244/labels', ['labels' => [17 => $row]])->assertUnprocessable();
        $this->putJson('/settings/nvr/nvr-150/labels', ['labels' => [1 => ['name' => str_repeat('x', 61), 'area' => '']]])->assertUnprocessable();
        $this->put('/settings/nvr/nvr-150/labels', ['labels' => [1 => $row, 32 => $row]])->assertRedirect();
        $this->put('/settings/nvr/nvr-150/labels', ['labels' => [1 => ['name' => '', 'area' => '']]])->assertRedirect();
        $this->assertSame(['Lobi · D1', 'Pintu · Lantai 2 · Lobi · D32'], array_column($registry->channels(), 'name'));
    }

    public function test_download_retries_with_index_uri_without_exporting_the_whole_file(): void
    {
        $this->mock(NvrClipEncoder::class)->shouldReceive('binary')->andReturn(null);
        $this->travelTo(new \DateTimeImmutable('2026-12-10T12:00:00+07:00'));
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $user = $this->admin();
        $start = strtotime('2026-12-09T10:52:57+07:00');
        $url = URL::temporarySignedRoute('nvr.download', now()->addHour(), [
            'camera' => 'nvr-244-d1', 'start' => $start, 'end' => $start + 60, 'owner' => $user->id,
        ]);
        $bytes = "\x00\x00\x00\x18ftypisom".str_repeat('x', 1000);
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        $index = '<CMSearchResult><responseStatusStrg>OK</responseStatusStrg><matchList><searchMatchItem><trackID>101</trackID>'
            .'<mediaSegmentDescriptor><playbackURI>rtsp://10.10.20.244/Streaming/tracks/101/?starttime=20261209T100000Z&amp;endtime=20261209T110000Z&amp;name=whole.mp4&amp;size=9999999</playbackURI></mediaSegmentDescriptor>'
            .'</searchMatchItem></matchList></CMSearchResult>';
        Http::preventStrayRequests();
        Http::fake([
            '*/ISAPI/ContentMgmt/search' => Http::sequence()->push('', 401, $challenge)->push($index)
                ->push('', 401, $challenge)->push(str_replace('10.10.20.244', 'example.invalid', $index)),
            '*/ISAPI/ContentMgmt/download' => Http::sequence()->push('', 401, $challenge)->push('Invalid request', 400)
                ->push('', 401, $challenge)->push($bytes)
                ->push('', 401, $challenge)->push('', 400)->push('', 401, $challenge)->push('', 400),
            '*/ISAPI/ContentMgmt/download?*' => Http::sequence()->push('', 401, $challenge)
                ->push('<ResponseStatus><subStatusCode>badXmlContent</subStatusCode><private>secret</private></ResponseStatus>', 400),
        ]);
        $file = $this->actingAs($user)->get($url)->assertOk()->assertDownload('nvr-244-d1_20261209_105257_105357_WIB.mp4');
        $this->assertSame($bytes, $file->streamedContent());
        Http::assertSent(fn ($request) => str_contains($request->body(), 'rtsp://10.10.20.244/Streaming/tracks/101/?starttime=20261209T105257Z&amp;endtime=20261209T105357Z</playbackURI>'));
        $this->getJson($url)->assertStatus(502)->assertSee('badXmlContent')->assertDontSee('secret');
        Http::assertNotSent(fn ($request) => str_contains(urldecode($request->url()).$request->body(), 'example.invalid'));
    }

    public function test_d1_clip_uses_original_file_identifiers_in_chronological_order(): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $device = app(NvrRegistry::class)->find('nvr-244');
        $uri = 'rtsp://10.10.20.244/Streaming/tracks/101/?starttime=20261109T%sZ&amp;endtime=20261109T%sZ&amp;name=%s&amp;size=50000';
        $item = static fn ($value) => '<searchMatchItem><trackID>101</trackID><mediaSegmentDescriptor><playbackURI>'.$value.'</playbackURI></mediaSegmentDescriptor></searchMatchItem>';
        $a = sprintf($uri, '231900', '232200', 'first');
        $b = sprintf($uri, '232200', '232500', 'second');
        $fixture = '<CMSearchResult><responseStatusStrg>OK</responseStatusStrg><matchList>'
            .$item(str_replace('10.10.20.244', '10.10.20.150', $a)).$item($b).$item($a).'</matchList></CMSearchResult>';
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        Http::preventStrayRequests();
        Http::fake(['*/ISAPI/ContentMgmt/search' => Http::sequence()->push('', 401, $challenge)->push($fixture)
            ->push('', 401, $challenge)->push(str_replace('232200Z&amp;name=first', '232159Z&amp;name=first', $fixture))]);
        $start = strtotime('2026-11-09T23:19:17+07:00');
        $index = app(NvrRecordingIndex::class);
        $files = $index->filesForClip($device, 1, $start, $start + 300);
        $this->assertSame([html_entity_decode($a), html_entity_decode($b)], array_column($files, 'uri'));
        $this->assertSame(17, $start - $files[0]['start']);
        $this->assertSame([], $index->filesForClip($device, 1, $start, $start + 300));
    }

    public function test_d13_retries_the_same_indexed_file_after_http_500_and_never_retries_denied_access(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-251', $this->configuration(['channels' => [13]]));
        $device = $registry->find('nvr-251');
        $start = strtotime('2026-12-13T15:56:59+07:00');
        $uri = 'rtsp://10.10.20.251:554/Streaming/tracks/1301/?starttime=20261213T155600Z&endtime=20261213T161000Z&name=clip13&size=50000';
        $files = [['start' => $start - 59, 'end' => $start + 781, 'uri' => $uri, 'size' => 50000]];
        $bytes = "\x00\x00\x00\x18ftypisom".str_repeat('x', 1000);
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        Http::preventStrayRequests();
        Http::fake([
            '*/ISAPI/ContentMgmt/download' => Http::sequence()->push('', 401, $challenge)->push('Error', 500)
                ->push('', 401, $challenge)->push('Forbidden', 403),
            '*/ISAPI/ContentMgmt/download?*' => Http::sequence()->push('', 401, $challenge)->push($bytes),
        ]);
        $reader = app(NvrRecordedFiles::class);
        [$input, $handles] = $reader->input($device, $files, $start);
        $this->assertSame('59', $input[array_search('-ss', $input, true) + 1]);
        $this->assertSame($bytes, stream_get_contents($handles[0], -1, 0));
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request['playbackURI'] === $uri);
        $this->expectExceptionMessage('Ekspor file asli ditolak (HTTP 403).');
        $reader->input($device, $files, $start);
    }

    public function test_d13_download_can_recover_through_encoder_after_both_export_methods_return_500(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-14T02:11:00+07:00'));
        app(NvrRegistry::class)->save('nvr-251', $this->configuration(['channels' => [13]]));
        $start = strtotime('2026-12-13T15:56:59+07:00');
        $user = $this->admin();
        $url = URL::temporarySignedRoute('nvr.download', now()->addHour(), [
            'camera' => 'nvr-251-d13', 'start' => $start, 'end' => $start + 300, 'owner' => $user->id,
        ]);
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        Http::preventStrayRequests();
        Http::fake(['*/ISAPI/ContentMgmt/download*' => Http::sequence()->push('', 401, $challenge)
            ->push('Error', 500)->push('', 401, $challenge)->push('Error', 500)]);
        $bytes = "\x00\x00\x00\x18ftypisom".str_repeat('x', 1000);
        $encoder = $this->mock(NvrClipEncoder::class);
        $encoder->shouldReceive('binary')->andReturn('fixture');
        $encoder->shouldReceive('encode')->once()
            ->withArgs(fn ($device, $channel, $from, $to) => $device['id'] === 'nvr-251' && $channel === 13 && $from === $start && $to === $start + 300)
            ->andReturnUsing(static function () use ($bytes): \Generator {
                yield $bytes;
            });
        $this->actingAs($user)->getJson($url)->assertOk()->assertDownload('nvr-251-d13_20261213_155659_160159_WIB.mp4')->assertStreamedContent($bytes);
    }

    public function test_d12_uses_authorized_rtsp_clip_after_export_rejection(): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration(['channels' => [12]]));
        $this->travelTo(new \DateTimeImmutable('2026-12-11T14:43:00+07:00'));
        $start = strtotime('2026-12-11T00:00:00+07:00');
        $user = $this->admin();
        $url = URL::temporarySignedRoute('nvr.download', now()->addHour(), [
            'camera' => 'nvr-244-d12', 'start' => $start, 'end' => $start + 300, 'owner' => $user->id,
        ]);
        $bytes = "\x00\x00\x00\x18ftypisom".str_repeat('x', 100);
        $encoder = $this->mock(NvrClipEncoder::class);
        $encoder->shouldReceive('binary')->andReturn('fixture');
        $encoder->shouldReceive('encode')->twice()->withArgs(fn ($device, $channel, $from, $to) => $device['id'] === 'nvr-244' && $channel === 12 && $from === $start && $to === $start + 300)
            ->andReturnUsing(static function () use ($bytes): \Generator {
                yield $bytes;
            });
        Http::preventStrayRequests();
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        $rejected = '<ResponseStatus><subStatusCode>badXmlContent</subStatusCode></ResponseStatus>';
        Http::fake([
            '*/ISAPI/ContentMgmt/search' => Http::sequence()->push('', 401, $challenge)->push('<CMSearchResult><responseStatusStrg>OK</responseStatusStrg><matchList><searchMatchItem><trackID>1201</trackID></searchMatchItem></matchList></CMSearchResult>'),
            '*/ISAPI/ContentMgmt/download*' => Http::sequence()->push('', 401, $challenge)->push($rejected, 400)
                ->push('', 401, $challenge)->push($rejected, 400)->push('', 401, $challenge)->push($rejected, 400),
        ]);
        $this->actingAs($user)->getJson($url)->assertOk()->assertDownload('nvr-244-d12_20261211_000000_000500_WIB.mp4')->assertStreamedContent($bytes);
        // Bind an already authorized playback session for the same D12 interval.
        $session = '0123456789abcdef';
        Cache::put('recording:v2:'.$user->id.':'.$session, ['nvr-244', 12, $start, $start + 300]);
        $preview = route('nvr.recording', ['nvr' => 'nvr-244', 'channel' => 12, 'start' => $start, 'end' => $start + 300, 'session' => $session, 'file' => 'compatible.mp4']);
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'video/mp4')->assertStreamedContent($bytes);
        $this->getJson($preview.'?status=1')->assertOk()->assertJsonPath('message', null);
        $encoder->shouldReceive('encode')->once()->andThrow(new HttpException(502, 'NVR menolak RTSP PLAY (457).'));
        $this->getJson($preview)->assertStatus(502);
        $this->getJson($preview.'?status=1')->assertOk()->assertJsonPath('message', 'NVR menolak RTSP PLAY (457).');
        $this->actingAs($this->admin())->get($preview)->assertNotFound();
        $this->getJson($preview.'?status=1')->assertNotFound();
    }

    public function test_download_clips_are_authorized_and_use_the_nvr_clock(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-30T14:00:00+07:00'));
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $user = User::factory()->create(['role' => 'manager', 'is_active' => true, 'camera_permissions' => ['nvr-244-d1'], 'can_view_recordings' => true]);
        $bytes = "\x00\x00\x00\x18ftypisom".str_repeat('x', 1000);
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        Http::preventStrayRequests();
        Http::fake([
            '*/ISAPI/ContentMgmt/search' => Http::sequence()->push('', 401, $challenge)
                ->push('<CMSearchResult><responseStatusStrg>OK</responseStatusStrg><matchList><searchMatchItem><trackID>101</trackID><timeSpan><startTime>2026-11-30T10:00:00Z</startTime><endTime>2026-11-30T11:00:00Z</endTime></timeSpan></searchMatchItem></matchList></CMSearchResult>'),
            '*/ISAPI/ContentMgmt/download' => Http::sequence()->push('', 401, $challenge)->push($bytes)
                ->push('', 401, $challenge)->push('<ResponseStatus>error</ResponseStatus>')
                ->push('', 401, $challenge)->push('', 403)
                ->push('', 401, $challenge)->push(''),
        ]);
        $data = ['camera' => 'nvr-244-d1', 'mode' => 'clip', 'date' => '2026-11-30', 'time' => '10:01:12', 'minutes' => 5];
        $this->postJson('/nvr/downloads', $data)->assertUnauthorized();
        $this->actingAs($user)->postJson('/nvr/downloads', ['camera' => 'nvr-244-d2'] + $data)->assertForbidden();
        $plan = $this->postJson('/nvr/downloads', $data)->assertOk()->assertJsonCount(1, 'parts')
            ->assertJsonPath('seconds', 300)->assertJsonPath('partial', false)->assertDontSee('Test-only');
        $url = $plan->json('parts.0.url');
        $this->get($url.'&extra=1')->assertForbidden();
        $this->actingAs($this->admin())->get($url)->assertForbidden();
        $file = $this->actingAs($user)->get($url)->assertOk()->assertDownload('nvr-244-d1_20261130_100112_100612_WIB.mp4');
        $this->assertSame($bytes, $file->streamedContent());
        Http::assertSent(fn ($request) => str_contains($request->body(), '/Streaming/tracks/101/?starttime=20261130T100112Z&amp;endtime=20261130T100612Z'));
        $this->getJson($url)->assertStatus(502)->assertJsonPath('message', 'NVR tidak mengirim file video yang dikenali untuk rentang ini.');
        $this->getJson($url)->assertStatus(502)->assertJsonPath('message', 'NVR menolak akses. Periksa izin unduh akun NVR.');
        $this->getJson($url)->assertStatus(502)->assertJsonPath('message', 'NVR mengirim file kosong. Periksa waktu rekaman.');
        $user->can_view_recordings = false;
        $user->save();
        $this->get($url)->assertForbidden();
        $this->postJson('/nvr/downloads', $data)->assertForbidden();
    }

    public function test_daily_export_splits_long_files_skips_gaps_and_stops_at_midnight(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-30T14:00:00+07:00'));
        app(NvrRegistry::class)->save('nvr-254', $this->configuration());
        $item = fn (string $from, string $to): string => '<searchMatchItem><trackID>101</trackID><timeSpan><startTime>2026-11-29T'.$from.'Z</startTime><endTime>2026-11-29T'.$to.'Z</endTime></timeSpan></searchMatchItem>';
        Http::preventStrayRequests();
        Http::fake(['*/ISAPI/ContentMgmt/search' => Http::sequence()
            ->push('', 401, ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'])
            ->push('<CMSearchResult><responseStatusStrg>OK</responseStatusStrg><matchList>'.$item('01:00:00', '01:17:00').$item('16:59:00', '17:10:00').'</matchList></CMSearchResult>')]);
        $this->actingAs($this->admin())->postJson('/nvr/downloads', ['camera' => 'nvr-254-d1', 'mode' => 'day', 'date' => '2026-11-29'])
            ->assertOk()->assertJsonCount(3, 'parts')->assertJsonPath('seconds', 1080)->assertJsonPath('partial', true)
            ->assertJsonPath('parts.0.from', '08:00:00')->assertJsonPath('parts.0.to', '08:15:00')
            ->assertJsonPath('parts.1.to', '08:17:00')->assertJsonPath('parts.2.from', '23:59:00')->assertJsonPath('parts.2.to', '24:00:00');
    }

    public function test_unavailable_or_invalid_download_periods_return_422(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-30T14:00:00+07:00'));
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        Http::preventStrayRequests();
        Http::fake(['*/ISAPI/ContentMgmt/search' => Http::sequence()
            ->push('', 401, ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'])
            ->push('<CMSearchResult><responseStatusStrg>NO MATCHES</responseStatusStrg><numOfMatches>0</numOfMatches></CMSearchResult>')]);
        $data = ['camera' => 'nvr-244-d1', 'mode' => 'clip', 'date' => '2026-11-29', 'time' => '12:00:00', 'minutes' => 5];
        $this->actingAs($this->admin())->postJson('/nvr/downloads', ['minutes' => 0] + $data)->assertJsonValidationErrors('minutes');
        $this->postJson('/nvr/downloads', ['time' => '23:59:00'] + $data)->assertUnprocessable();
        $this->postJson('/nvr/downloads', ['date' => '2026-12-01'] + $data)->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson('/nvr/downloads', $data)->assertUnprocessable()->assertJsonPath('message', 'Tidak ada rekaman pada rentang ini.');
    }

    public function test_coverage_preserves_recording_gaps_and_merges_overlapping_files(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-30T14:00:00+07:00'));
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        $item = fn (string $start, string $end): string => '<searchMatchItem><trackID>101</trackID><timeSpan><startTime>'.$start.'</startTime><endTime>'.$end.'</endTime></timeSpan></searchMatchItem>';
        $result = fn (string $status, int $total, string $matches): string => '<CMSearchResult xmlns="urn:test"><responseStatusStrg>'.$status.'</responseStatusStrg><numOfMatches>'.$total.'</numOfMatches><matchList>'.$matches.'</matchList></CMSearchResult>';
        Http::preventStrayRequests();
        Http::fake(['*/ISAPI/ContentMgmt/search' => Http::sequence()
            ->push('', 401, $challenge)
            ->push($result('MORE', 5, $item('2026-11-28T04:00:00Z', '2026-11-28T04:30:00Z')))
            ->push('', 401, $challenge)
            ->push($result('NO MATCHES', 0, ''))
            ->push('', 401, $challenge)
            ->push($result('MORE', 3,
                $item('2026-11-30T07:00:00Z', '2026-11-30T08:00:00Z')
                .$item('2026-11-30T07:30:00Z', '2026-11-30T08:10:00Z')))
            ->push('', 401, $challenge)
            ->push($result('OK', 1, $item('2026-11-30T12:00:00Z', '2026-11-30T14:10:00Z')))]);
        $stamp = fn (string $time): int => (new \DateTimeImmutable('2026-11-30T'.$time.'+07:00'))->getTimestamp();
        $this->actingAs($this->admin())->getJson('/nvr/playback?camera=nvr-244-d1&date=2026-11-30&coverage=1')
            ->assertOk()->assertExactJson([
                'ranges' => [
                    ['start' => $stamp('07:00:00'), 'end' => $stamp('08:10:00')],
                    ['start' => $stamp('12:00:00'), 'end' => $stamp('14:00:00')],
                ],
                'until' => $stamp('14:00:00'),
            ]);
        Http::assertSent(fn ($request) => str_contains($request->body(), '<searchResultPostion>2</searchResultPostion>'));
    }

    public function test_249_d15_keeps_wib_in_the_index_gateway_and_download_and_reports_capacity_errors(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-14T03:25:00+07:00'));
        app(NvrRegistry::class)->save('nvr-249', $this->configuration(['channels' => [15], 'http_port' => 8017, 'rtsp_port' => 8018]));
        $this->fakeIndex('2026-11-19T09:35:48Z', 15);
        $start = strtotime('2026-12-01T20:59:34+07:00');
        $encoder = $this->mock(NvrClipEncoder::class);
        $encoder->shouldReceive('binary')->andReturn('fixture');
        $user = $this->admin();
        $clip = $this->actingAs($user)->getJson('/nvr/playback?camera=nvr-249-d15&start=2026-12-01T20:59:34')
            ->assertOk()->assertJsonPath('start', $start)->json();
        Http::assertSent(fn ($request) => str_contains($request->body(), '<endTime>2026-12-14T03:25:00Z</endTime>'));
        $challenge = ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'];
        Http::fake([
            '127.0.0.1:8898/*' => Http::response("#EXTM3U\nsegment.mp4"),
            '*/ISAPI/ContentMgmt/download' => Http::sequence()->push('', 401, $challenge)->push("\x00\x00\x00\x18ftypisom"),
        ]);
        $this->get($clip['url'])->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), '/rec-nvr-249-d15-20261201T205934Z-20261201T210434Z-'));
        $url = URL::temporarySignedRoute('nvr.download', now()->addHour(), [
            'camera' => 'nvr-249-d15', 'start' => $start, 'end' => $start + 300, 'owner' => $user->id,
        ]);
        $this->get($url)->assertOk()->assertDownload('nvr-249-d15_20261201_205934_210434_WIB.mp4');
        Http::assertSent(fn ($request) => str_contains($request->body(), ':8018/Streaming/tracks/1501/?starttime=20261201T205934Z&amp;endtime=20261201T210434Z'));
        $encoder->shouldReceive('encode')->once()->andThrow(new HttpException(503, 'RTSP DESCRIBE 453', null, ['Retry-After' => '22']));
        $this->getJson($clip['compatibleUrl'])->assertStatus(503);
        $this->getJson($clip['compatibleUrl'].'?status=1')->assertOk()->assertJsonPath('retryAfter', 22);
        $encoder->shouldReceive('encode')->once()->andReturnUsing(static function (): \Generator {
            yield 'video';
        });
        $this->get($clip['compatibleUrl'])->assertOk()->assertStreamedContent('video');
        $this->getJson($clip['compatibleUrl'].'?status=1')->assertOk()->assertJsonPath('message', null)->assertJsonMissingPath('retryAfter');
    }

    public static function localRecordingClocks(): array
    {
        return [
            ['nvr-200', '2026-11-14T16:54:58', '14/11/2026 16:54:58', '20261114T165458Z', '20261114T165958Z'],
            ['nvr-251', '2026-11-01T20:25:34', '01/11/2026 20:25:34', '20261101T202534Z', '20261101T203034Z'],
            ['nvr-150', '2026-11-20T23:59:58', '20/11/2026 23:59:58', '20261120T235958Z', '20261121T000000Z'],
        ];
    }

    #[DataProvider('localRecordingClocks')]
    public function test_playback_uses_the_recorder_wall_clock(string $nvr, string $start, string $label, string $wireStart, string $wireEnd): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-11-30T10:00:00+07:00'));
        app(NvrRegistry::class)->save($nvr, $this->configuration());
        $this->fakeIndex($start.'Z');
        $page = $this->actingAs($this->admin())->get('/nvr/playback?camera='.$nvr.'-d1&start='.$start);
        $page->assertOk()->assertSee($label.' WIB')->assertSee('value="'.substr($start, 0, 10).'"', false)->assertSee('recording-player');
        Http::fake(['127.0.0.1:8898/*' => Http::response("#EXTM3U\nsegment.mp4")]);
        $this->get($page->viewData('url'))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), '/rec-'.$nvr.'-d1-'.$wireStart.'-'.$wireEnd.'-'));
    }

    public static function roles(): array
    {
        return [['manager'], ['hrd']];
    }

    #[DataProvider('roles')]
    public function test_non_admins_cannot_change_nvr_credentials(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $this->actingAs($user)->putJson('/nvr/nvr-244', $this->configuration())->assertForbidden();
        $this->assertDatabaseMissing('workspace_settings', ['key' => 'nvr-244']);
    }

    public function test_admin_saves_encrypted_password_and_blank_preserves_it_without_exposing_secrets(): void
    {
        $this->actingAs($this->admin())->put('/nvr/nvr-244', $this->configuration())->assertRedirect('/settings');
        $payload = DB::table('workspace_settings')->where('key', 'nvr-244')->value('payload');
        $this->assertStringNotContainsString('Test-only@Password:123', $payload);
        $stored = json_decode($payload, true);
        $this->assertSame('Test-only@Password:123', Crypt::decryptString($stored['secret']));
        $this->put('/nvr/nvr-244', $this->configuration(['password' => '', 'name' => 'Pintu masuk']))->assertRedirect('/settings');
        $this->assertSame($stored['secret'], app(NvrRegistry::class)->find('nvr-244')['secret']);
        $this->get('/settings')->assertOk()->assertSee('Pintu masuk')->assertDontSee('Test-only@Password:123')->assertDontSee($stored['secret']);
    }

    public function test_admin_reset_restores_defaults_only_for_selected_nvr_and_revokes_streams(): void
    {
        Http::preventStrayRequests();
        $registry = app(NvrRegistry::class);
        $defaults = $registry->find('nvr-244');
        $registry->save('nvr-244', $this->configuration(['http_port' => 8001, 'rtsp_port' => 10554, 'channels' => [3, 4]]));
        $registry->save('nvr-150', $this->configuration(['channels' => [32]]));
        $otherNvr = $registry->find('nvr-150');
        $gatewaySecret = $registry->readSecret();

        $this->actingAs($this->admin())->delete('/nvr/nvr-244')->assertRedirect('/settings')->assertSessionHas('status');

        $this->assertDatabaseMissing('workspace_settings', ['key' => 'nvr-244']);
        $this->assertSame($defaults, $registry->find('nvr-244'));
        $this->assertSame($otherNvr, $registry->find('nvr-150'));
        $this->assertSame($gatewaySecret, $registry->readSecret());
        $this->assertSame(['nvr-150-d32-main', 'nvr-150-d32-sub'], array_values(array_filter(array_keys(json_decode($registry->gatewayConfiguration(), true)['paths']), fn ($key) => ! str_starts_with($key, '~'))));
        $this->get('/nvr-stream/nvr-244/3/sub/index.m3u8')->assertNotFound();
        $this->get('/nvr-stream/nvr-244/3/main/segment1.mp4')->assertNotFound();
        Http::assertNothingSent();
    }

    #[DataProvider('roles')]
    public function test_non_admin_cannot_reset_saved_configuration(string $role): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration());
        $before = $registry->find('nvr-244');
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);

        $this->actingAs($user)->deleteJson('/nvr/nvr-244')->assertForbidden();

        $this->assertSame($before, $registry->find('nvr-244'));
    }

    public function test_reset_rejects_unknown_target_without_deleting_other_settings(): void
    {
        $registry = app(NvrRegistry::class);
        $secret = $registry->readSecret();

        $this->actingAs($this->admin())->deleteJson('/nvr/nvr_gateway_secret')->assertNotFound();

        $this->assertSame($secret, $registry->readSecret());
    }

    public function test_all_channels_can_be_saved_for_sixteen_and_thirty_two_channel_nvrs(): void
    {
        $this->actingAs($this->admin());
        foreach (['nvr-244' => 16, 'nvr-150' => 32] as $nvr => $count) {
            $this->put('/nvr/'.$nvr, $this->configuration(['channels' => range(1, $count)]))->assertRedirect('/settings');
            $this->assertSame(range(1, $count), app(NvrRegistry::class)->find($nvr)['channels']);
        }
        $this->putJson('/nvr/nvr-244', $this->configuration(['channels' => []]))->assertUnprocessable()->assertJsonValidationErrors('channels');
        $this->assertCount(16, app(NvrRegistry::class)->find('nvr-244')['channels']);
    }

    public function test_custom_http_ports_are_used_for_recording_search_and_do_not_replace_rtsp_ports(): void
    {
        $registry = app(NvrRegistry::class);
        $this->actingAs($this->admin())->get('/settings')->assertOk()
            ->assertSee('10.10.20.246:8022 · RTSP 8023')->assertSee('10.10.20.249:8017 · RTSP 8018')->assertSee('10.10.20.250:8001');
        $this->assertSame([], $registry->channels());
        $this->put('/nvr/nvr-246', $this->configuration(['http_port' => 8022, 'rtsp_port' => 8554]))->assertRedirect('/settings');
        $this->assertStringContainsString('10.10.20.246:8554/Streaming/Channels/102', $registry->gatewayConfiguration());
        Http::preventStrayRequests();
        Http::fake(['http://10.10.20.246:8022/ISAPI/ContentMgmt/search' => Http::sequence()
            ->push('', 401, ['WWW-Authenticate' => 'Digest realm="test", nonce="fixture", qop="auth"'])
            ->push('<CMSearchResult><responseStatusStrg>NO MATCHES</responseStatusStrg><numOfMatches>0</numOfMatches></CMSearchResult>')]);
        $this->get('/nvr/playback?camera=nvr-246-d1')->assertOk()->assertSee('Tidak ada rekaman');
        Http::assertSent(fn ($request) => $request->url() === 'http://10.10.20.246:8022/ISAPI/ContentMgmt/search');
        $this->delete('/nvr/nvr-246')->assertRedirect('/settings');
        $this->assertSame(8022, $registry->find('nvr-246')['http_port']);
        $this->assertSame(8023, $registry->find('nvr-246')['rtsp_port']);
        $this->assertFalse($registry->find('nvr-246')['enabled']);
    }

    public function test_directory_opens_only_the_selected_account_with_grouped_camera_permissions(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-246', $this->configuration(['name' => 'Produksi']));
        $registry->save('nvr-244', $this->configuration());
        $registry->saveLabels('nvr-246', [1 => ['name' => 'Pintu <utara>', 'area' => 'Gudang']]);
        $user = User::factory()->create(['role' => 'hrd', 'camera_permissions' => ['nvr-246-d1']]);
        $this->actingAs($this->admin())->get('/settings/users')->assertOk()->assertSee($user->email)->assertDontSee('camera_permissions[]');
        $this->get('/settings/users?account='.$user->id)->assertOk()
            ->assertSee('Pintu <utara>')->assertDontSee('Pintu <utara>', false)
            ->assertSee('value="nvr-246-d1" checked', false)->assertDontSee('value="nvr-244-d1" checked', false);
        $this->get('/settings/users?account=new')->assertOk()->assertSee('Buat akun')->assertDontSee('value="nvr-246-d1" checked', false);
        $this->actingAs($user)->get('/settings/users?account=new')->assertForbidden();
    }

    public function test_invalid_nvr_target_channels_and_missing_credentials_are_rejected(): void
    {
        $this->actingAs($this->admin());
        $this->putJson('/nvr/nvr-999', $this->configuration())->assertNotFound();
        $this->putJson('/nvr/nvr-244', $this->configuration(['password' => null]))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/nvr/nvr-244', $this->configuration(['channels' => [17]]))->assertUnprocessable()->assertJsonValidationErrors('channels.0');
        $this->putJson('/nvr/nvr-244', $this->configuration(['channels' => [1, 1]]))->assertUnprocessable()->assertJsonValidationErrors('channels.0');
        $this->putJson('/nvr/nvr-244', $this->configuration(['rtsp_port' => 65536]))->assertUnprocessable()->assertJsonValidationErrors('rtsp_port');
    }

    public function test_host_and_secret_injection_are_ignored_and_names_are_escaped(): void
    {
        $this->actingAs($this->admin())->put('/nvr/nvr-244', $this->configuration([
            'name' => '<script>alert(1)</script>', 'host' => '169.254.169.254', 'secret' => 'attacker',
        ]))->assertRedirect('/settings');
        $this->assertSame('10.10.20.244', app(NvrRegistry::class)->find('nvr-244')['host']);
        $this->get('/nvr')->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_only_assigned_channels_are_listed_and_streams_enforce_permissions(): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $user = User::factory()->create(['role' => 'manager', 'is_active' => true, 'camera_permissions' => ['nvr-244-d1']]);
        Http::preventStrayRequests();
        $this->actingAs($user)->get('/nvr')->assertOk()->assertViewHas('channels', fn ($channels) => array_column($channels, 'id') === ['nvr-244-d1'])->assertDontSee('Password NVR');
        $this->get('/nvr-stream/nvr-244/2/sub/index.m3u8')->assertForbidden();
        $this->get('/nvr-stream/nvr-244/2/main/segment1.mp4')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_authorized_playlist_and_segments_stay_on_protected_routes(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration());
        $password = $registry->readSecret();
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8898/nvr-244-d1-sub/index.m3u8' => Http::response("#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=512000\nstream.m3u8\n"),
            'http://127.0.0.1:8898/nvr-244-d1-sub/stream.m3u8' => Http::response("#EXTM3U\n#EXT-X-MAP:URI=\"init.mp4\"\n#EXTINF:2,\nsegment1.mp4\n"),
            'http://127.0.0.1:8898/nvr-244-d1-sub/segment1.mp4' => Http::response('test-video-bytes'),
        ]);
        $this->actingAs($this->admin());
        $this->get('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl')->assertDontSee($password);
        $this->get('/nvr-stream/nvr-244/1/sub/stream.m3u8')->assertOk()->assertSee('init.mp4');
        $this->get('/nvr-stream/nvr-244/1/sub/segment1.mp4')->assertOk()->assertContent('test-video-bytes');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.$password));
        Http::assertSentCount(3);
    }

    public static function invalidUris(): array
    {
        return [['https://other.example/segment.mp4'], ['../nvr-251/segment.mp4'], ['//127.0.0.1:8898/segment.mp4'], ['segment.mp4?password=secret']];
    }

    #[DataProvider('invalidUris')]
    public function test_upstream_playlist_cannot_bypass_channel_authorization(string $uri): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8898/nvr-244-d1-sub/index.m3u8' => Http::response("#EXTM3U\n#EXT-X-MAP:URI=\"$uri\"\n")]);
        $this->actingAs($this->admin())->get('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertStatus(502)->assertDontSee($uri, false);
        Http::assertSentCount(1);
    }

    public function test_live_conversion_is_limited_to_the_authorized_main_channel(): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        $user = User::factory()->create(['role' => 'manager', 'is_active' => true, 'camera_permissions' => ['nvr-244-d1']]);
        $this->mock(NvrClipEncoder::class)->shouldReceive('live')->once()->with('nvr-244', 1)
            ->andReturnUsing(static function (): \Generator {
                yield 'fragment-one';
                yield 'fragment-two';
            });
        $wall = $this->actingAs($user)->get('/nvr')->assertOk();
        $url = $wall->viewData('channels')[0]['compatibleUrl'];
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4')->assertStreamedContent('fragment-onefragment-two');
        $this->get('/nvr-stream/nvr-244/2/main/compatible.mp4')->assertForbidden();
        $this->get('/nvr-stream/nvr-244/1/sub/compatible.mp4')->assertNotFound();
        $this->get('/nvr-stream/nvr-244/3/main/compatible.mp4')->assertNotFound();
    }

    public function test_disabled_or_removed_channel_stops_access_before_gateway_request(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration(['enabled' => false]));
        Http::preventStrayRequests();
        $this->actingAs($this->admin())->get('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertNotFound();
        $registry->save('nvr-244', $this->configuration(['channels' => [2]]));
        $this->get('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_only_verified_cameras_prefer_main_in_live_view_and_label_preview(): void
    {
        $registry = app(NvrRegistry::class);
        foreach (['nvr-246', 'nvr-249', 'nvr-244'] as $device) {
            $registry->save($device, $this->configuration(['channels' => range(1, 16)]));
        }
        $this->actingAs($this->admin())->get('/nvr')->assertOk()
            ->assertViewHas('channels', fn ($channels) => collect($channels)->where('gridMain', true)->pluck('id')->all() === [
                'nvr-246-d5', 'nvr-246-d6', 'nvr-246-d7', 'nvr-246-d11', 'nvr-246-d12', 'nvr-246-d14', 'nvr-249-d1', 'nvr-249-d2',
            ]);
        $this->get('/settings/cameras?nvr=nvr-246')->assertOk()
            ->assertSee('data-preview-url="'.url('/nvr-stream/nvr-246/5/main/index.m3u8').'"', false)
            ->assertSee('data-alternate-url="'.url('/nvr-stream/nvr-246/5/sub/index.m3u8').'"', false)
            ->assertSee('data-preview-url="'.url('/nvr-stream/nvr-246/1/sub/index.m3u8').'"', false);
    }

    public function test_only_live_index_failure_signals_a_profile_switch_for_authorized_cameras(): void
    {
        app(NvrRegistry::class)->save('nvr-249', $this->configuration(['channels' => [3, 4]]));
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8898/nvr-249-d3-*' => Http::response('private RTSP error', 500)]);
        $user = User::factory()->create(['role' => 'manager', 'camera_permissions' => ['nvr-249-d3'], 'is_active' => true]);
        $this->actingAs($user)->get('/nvr-stream/nvr-249/4/main/index.m3u8')->assertForbidden();
        Http::assertNothingSent();
        foreach (['main', 'sub'] as $profile) {
            $this->get('/nvr-stream/nvr-249/3/'.$profile.'/index.m3u8')->assertStatus(424)->assertDontSee('private RTSP error');
        }
        $this->get('/nvr-stream/nvr-249/3/sub/segment.mp4')->assertStatus(502);
        Http::assertSentCount(3);
    }

    public function test_live_check_reports_each_profile_without_disclosing_stream_urls(): void
    {
        Storage::fake('local');
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-246', $this->configuration(['channels' => [5, 6], 'rtsp_port' => 8023]));
        $base = 'http://127.0.0.1:8898/nvr-246-d';
        Http::preventStrayRequests();
        Http::fake([
            $base.'5-sub/index.m3u8' => Http::response('rtsp://private:password@device', 404),
            $base.'5-main/index.m3u8' => Http::response("#EXTM3U\n#EXT-X-STREAM-INF:CODECS=\"hvc1.1.6.L93\"\nvideo.m3u8"),
            $base.'5-main/video.m3u8' => Http::response("#EXTM3U\n#EXTINF:2,\nseg1.mp4\n#EXTINF:2,\nseg2.mp4\n"),
            $base.'5-main/seg2.mp4' => Http::response('moof---mdat---'),
            $base.'6-sub/index.m3u8' => Http::response("#EXTM3U\nhttp://other.example/playlist.m3u8"),
            $base.'6-main/index.m3u8' => Http::response('secret', 302, ['Location' => 'http://other.example']),
        ]);
        $this->artisan('sentra:cek-live 246 5 6')
            ->expectsOutputToContain('HTTP 404 dari gateway saat meminta indeks')
            ->expectsOutputToContain('Segmen diterima · H.265')
            ->expectsOutputToContain('Playlist belum memuat segmen yang didukung')
            ->expectsOutputToContain('HTTP 302 dari gateway saat meminta indeks')
            ->doesntExpectOutputToContain('rtsp://')
            ->assertFailed();
        Http::assertSentCount(6);
    }

    public function test_live_check_only_reads_enabled_channels_and_accepts_fmp4(): void
    {
        app(NvrRegistry::class)->save('nvr-246', $this->configuration(['channels' => [5]]));
        Http::preventStrayRequests();
        $this->artisan('sentra:cek-live 246 5 9')->assertExitCode(2);
        Http::assertNothingSent();
        Http::fake([
            'http://127.0.0.1:8898/nvr-246-d5-*/index.m3u8' => Http::response("#EXTM3U\n#EXT-X-STREAM-INF:CODECS=\"avc1.64001f\"\nvideo.m3u8"),
            'http://127.0.0.1:8898/nvr-246-d5-*/video.m3u8' => Http::response("#EXTM3U\n#EXTINF:2,\nstream.m4s"),
            'http://127.0.0.1:8898/nvr-246-d5-*/stream.m4s' => Http::response('moof---mdat---'),
        ]);
        $this->artisan('sentra:cek-live 246 5')->expectsOutputToContain('Segmen diterima · H.264')->assertSuccessful();
        Http::assertSentCount(6);
    }

    public function test_missing_gateway_path_is_distinguished_from_an_unavailable_camera(): void
    {
        $disk = Storage::fake('local');
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration());
        $config = 'nvr-gateway/mediamtx.yml';
        $disk->put($config, $registry->gatewayConfiguration());
        $registry->save('nvr-246', $this->configuration(['http_port' => 8022, 'rtsp_port' => 8023]));
        $stream = '/nvr-stream/nvr-246/1/sub/index.m3u8';
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8898/nvr-246-d1-sub/index.m3u8' => Http::response('private gateway error', 404)]);
        $this->actingAs($this->admin())->get($stream)->assertStatus(409)->assertSee('belum terdaftar di gateway')
            ->assertDontSee('rtsp://')->assertDontSee('private gateway error');

        $disk->put($config, $registry->gatewayConfiguration());
        $this->get($stream)->assertStatus(502);
        $disk->delete($config);
        $this->get($stream)->assertStatus(502);
    }

    public function test_gateway_failures_do_not_expose_upstream_credentials_or_redirects(): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8898/nvr-244-d1-sub/index.m3u8' => Http::response('rtsp://viewer:password@10.10.20.244', 302, ['Location' => 'http://other.example'])]);
        $this->actingAs($this->admin())->get('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertStatus(502)->assertDontSee('rtsp://')->assertHeaderMissing('Location');
        Http::assertSentCount(1);
    }

    public function test_gateway_configuration_uses_only_enabled_channels_with_encoded_credentials(): void
    {
        $registry = app(NvrRegistry::class);
        $registry->save('nvr-244', $this->configuration(['channels' => [1], 'rtsp_port' => 10554]));
        $configuration = json_decode($registry->gatewayConfiguration(), true);
        $this->assertSame(['nvr-244-d1-main', 'nvr-244-d1-sub'], array_slice(array_keys($configuration['paths']), 0, 2));
        $this->assertSame('rtsp://viewer:Test-only%40Password%3A123@10.10.20.244:10554/Streaming/Channels/102', $configuration['paths']['nvr-244-d1-sub']['source']);
        $playback = array_key_last($configuration['paths']);
        $this->assertMatchesRegularExpression($playback.'~', 'rec-nvr-244-d1-20260101T000000Z-20260101T000500Z-1234567890abcdef');
        $this->assertStringEndsWith('/Streaming/tracks/101/?starttime=$G1&endtime=$G2', $configuration['paths'][$playback]['source']);
        $this->assertTrue($configuration['paths']['nvr-244-d1-sub']['sourceOnDemand']);
        $this->assertFalse($configuration['paths']['nvr-244-d1-sub']['record']);
        $this->assertSame('127.0.0.1:8898', $configuration['hlsAddress']);
        $this->assertSame($registry->readSecret(), $configuration['hlsCDNSecret']);
        $this->assertSame(['127.0.0.1'], $configuration['authInternalUsers'][0]['ips']);
        $this->assertSame([['action' => 'read', 'path' => '']], $configuration['authInternalUsers'][0]['permissions']);
        $this->assertFalse($configuration['api']);
        $this->assertCount(9, $registry->administrative());
    }

    public function test_connection_failure_returns_unavailable_without_internal_error(): void
    {
        app(NvrRegistry::class)->save('nvr-244', $this->configuration());
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8898/nvr-244-d1-sub/index.m3u8' => Http::failedConnection()]);
        $this->actingAs($this->admin())->get('/nvr-stream/nvr-244/1/sub/index.m3u8')->assertStatus(503)->assertSee('Gateway belum tersedia');
        Http::assertSentCount(1);
    }
}
