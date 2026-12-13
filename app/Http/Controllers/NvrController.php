<?php

namespace App\Http\Controllers;

use App\Support\NvrClipEncoder;
use App\Support\NvrRecordingIndex;
use App\Support\NvrRegistry;
use App\Support\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class NvrController extends Controller
{
    public function index(Request $request, NvrRegistry $registry): View
    {
        return view('nvrs', ['channels' => $registry->channels($request->user()), 'hiddenAreas' => $registry->hiddenAreas()]);
    }

    public function settings(Request $request, NvrRegistry $registry): View
    {
        $devices = $registry->administrative();
        $areas = collect($devices)->pluck('labels')->flatten(1)->pluck('area')->filter(fn ($area) => $area !== null && $area !== '')
            ->unique(fn ($area) => mb_strtolower($area))->sort();
        $hiddenAreas = $registry->hiddenAreas();

        $selected = null;
        if ($request->routeIs('settings.cameras')) {
            $id = $request->string('nvr', $devices[0]['id'])->toString();
            $selected = collect($devices)->firstWhere('id', $id);
            abort_unless($selected, 404);
        }

        $previewChannels = $selected ? collect($registry->channels($request->user()))->where('nvr', $selected['id'])->keyBy('channel') : collect();

        return view('nvr-settings', compact('devices', 'areas', 'selected', 'previewChannels', 'hiddenAreas'));
    }

    public function areaButton(Request $request, NvrRegistry $registry): RedirectResponse
    {
        $data = $request->validate(['area' => ['required', 'string', 'max:60'], 'visible' => ['required', 'boolean'],
            'nvr' => ['required', 'string', 'max:40']]);
        $registry->find($data['nvr']);
        $registry->setAreaButton($data['area'], (bool) $data['visible']);

        return redirect()->route('settings.cameras', ['nvr' => $data['nvr']])->with('status', 'Tombol area Live View diperbarui.');
    }

    public function labels(string $nvr, Request $request, NvrRegistry $registry): RedirectResponse
    {
        $device = $registry->find($nvr);
        $keys = implode(',', range(1, $nvr === 'nvr-150' ? 32 : 16));
        $data = $request->validate([
            'labels' => ['required', 'array:'.$keys],
            'labels.*' => ['array:name,area'],
            'labels.*.name' => ['present', 'nullable', 'string', 'max:60'],
            'labels.*.area' => ['present', 'nullable', 'string', 'max:60'],
        ]);
        $registry->saveLabels($nvr, $data['labels']);
        SecurityAudit::record('camera.labels.updated', $nvr);

        return redirect()->route('settings.cameras', ['nvr' => $nvr])->with('status', 'Nama dan area kamera '.$device['name'].' disimpan. Muat ulang Live View untuk melihat perubahan.');
    }

    public function playback(Request $request, NvrRegistry $registry, NvrRecordingIndex $index): View|JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canViewRecordings(), 403);
        $channels = collect($registry->channels($user))->keyBy('id');
        $camera = $channels->first();
        if ($request->has('camera')) {
            $camera = $channels->get($request->string('camera')->toString());
            abort_unless($camera, 404);
        }

        $device = $camera ? $registry->find($camera['nvr']) : null;
        $period = $device ? $index->oldest($device, $camera['channel']) : null;
        $oldest = isset($period['oldest']) ? CarbonImmutable::createFromTimestamp($period['oldest'], 'Asia/Jakarta') : null;
        $now = CarbonImmutable::now('Asia/Jakarta');
        $day = ($oldest ?? $now)->startOfDay();
        $warning = null;
        $clip = null;
        $chosen = null;

        if ($oldest && $request->has('date')) {
            $selected = $this->playbackTime($request->string('date')->toString(), 'Y-m-d');
            if ($selected && $selected->gte($oldest->startOfDay()) && $selected->lte($now->startOfDay())) {
                $day = $selected;
            } else {
                $warning = 'Tanggal pilihan berada di luar periode rekaman.';
            }
        }

        if ($oldest && $request->has('start')) {
            $value = $request->string('start')->toString();
            $chosen = $this->playbackTime($value, strlen($value) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s');
            if (! $chosen || $chosen->lt($oldest) || $chosen->gte($now) || ($request->has('date') && ! $chosen->isSameDay($day))) {
                $warning = 'Waktu pilihan berada di luar periode. Pilih waktu mulai yang tersedia.';
            } elseif (! $request->has('date')) {
                $day = $chosen->startOfDay();
            }
        }

        $dayMin = max($day->timestamp, $oldest?->timestamp ?? $day->timestamp);
        $dayEnd = min($day->addDay()->timestamp, $now->timestamp);
        if ($request->expectsJson() && $request->boolean('coverage')) {
            if (! $oldest || ! $device || $warning || $dayMin >= $dayEnd) {
                return response()->json(['message' => $warning ?? $period['error'] ?? 'Tidak ada rekaman untuk tanggal ini.'], 422);
            }
            try {
                $ranges = $index->ranges($device, $camera['channel'], $dayMin, $dayEnd);
            } catch (\RuntimeException) {
                return response()->json(['message' => 'Indeks untuk tanggal ini tidak dapat dibaca dari NVR.'], 503);
            }

            return response()->json(['ranges' => $ranges, 'until' => $dayEnd]);
        }
        if ($chosen && ! $warning && $oldest) {
            $start = $chosen->timestamp;
            $end = min($start + 300, $dayEnd);
            $session = bin2hex(random_bytes(8));
            Cache::put('recording:v2:'.$user->id.':'.$session, [$camera['nvr'], $camera['channel'], $start, $end], now()->addMinutes(20));
            SecurityAudit::record('playback.requested', $camera['id'].' '.gmdate('Y-m-d H:i:s', $start).' UTC');
            $clip = [
                'start' => $start, 'end' => $end,
                'url' => route('nvr.recording', ['nvr' => $camera['nvr'], 'channel' => $camera['channel'],
                    'start' => $start, 'end' => $end, 'session' => $session, 'file' => 'index.m3u8']),
                'compatibleUrl' => app(NvrClipEncoder::class)->binary() ? route('nvr.recording', ['nvr' => $camera['nvr'], 'channel' => $camera['channel'],
                    'start' => $start, 'end' => $end, 'session' => $session, 'file' => 'compatible.mp4']) : null,
            ];
        }

        if ($request->expectsJson()) {
            if (! $clip) {
                return response()->json(['message' => $warning ?? $period['error'] ?? 'Tidak ada rekaman untuk waktu ini.'], 422);
            }

            return response()->json($clip);
        }

        $groups = [];
        foreach ($registry->administrative() as $device) {
            $items = [];
            foreach (range(1, $device['id'] === 'nvr-150' ? 32 : 16) as $number) {
                $key = $device['id'].'-d'.$number;
                if ($user->isAdministrator() || $channels->has($key)) {
                    $items[$number] = $channels->get($key);
                }
            }
            if ($items !== []) {
                $groups[] = ['id' => $device['id'], 'name' => $device['name'], 'items' => $items];
            }
        }

        $url = $clip['url'] ?? null;
        $start = $chosen && ! $warning ? $chosen : CarbonImmutable::createFromTimestamp($dayMin, 'Asia/Jakarta');

        return view('nvr-playback', compact('groups', 'camera', 'period', 'oldest', 'now', 'day', 'dayMin', 'dayEnd', 'start', 'clip', 'url', 'warning'));
    }

    private function playbackTime(string $value, string $format): ?CarbonImmutable
    {
        if (! CarbonImmutable::canBeCreatedFromFormat($value, $format)) {
            return null;
        }
        $time = CarbonImmutable::createFromFormat('!'.$format, $value, 'Asia/Jakarta');

        return $time && $time->format($format) === $value ? $time : null;
    }

    public function update(string $nvr, Request $request, NvrRegistry $registry): RedirectResponse
    {
        $row = $registry->find($nvr);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'http_port' => ['required', 'integer', 'between:1,65535'],
            'rtsp_port' => ['required', 'integer', 'between:1,65535'], 'username' => ['required', 'string', 'max:80'],
            'password' => ['nullable', 'string', 'max:128'], 'enabled' => ['required', 'boolean'],
            'channels' => ['required', 'array', 'min:1', 'max:32'],
            'channels.*' => ['required', 'integer', 'distinct', 'between:1,'.($row['id'] === 'nvr-150' ? 32 : 16)],
        ]);
        if ($data['enabled'] && empty($data['password']) && $row['secret'] === '') {
            throw ValidationException::withMessages(['password' => 'Isi password NVR sebelum mengaktifkan tayangan.']);
        }
        $registry->save($nvr, $data);

        return redirect()->route('settings.nvr')->with('status', 'Pengaturan disimpan. Gateway yang berjalan memuat ulang dalam beberapa detik; periksa tayangan untuk memastikan video aktif.');
    }

    public function reset(string $nvr, NvrRegistry $registry): RedirectResponse
    {
        $registry->reset($nvr);

        return redirect()->route('settings.nvr')->with('status', 'Konfigurasi '.$nvr.' di Sentra direset ke nilai awal dan tayangannya dinonaktifkan. Pengaturan serta rekaman pada perangkat NVR tidak berubah.');
    }

    public function stream(string $nvr, int $channel, string $profile, string $file, Request $request, NvrRegistry $registry): Response|StreamedResponse
    {
        $row = $registry->find($nvr);
        abort_unless($row['enabled'] && $row['secret'] !== '' && in_array($channel, $row['channels'], true), 404);
        abort_unless($request->user()->canViewCamera($nvr.'-d'.$channel), 403);
        abort_unless(in_array($profile, ['main', 'sub'], true) && preg_match('/\A[a-zA-Z0-9_-]+\.(m3u8|mp4|m4s|ts)\z/', $file), 404);
        $path = $nvr.'-d'.$channel.'-'.$profile;
        if ($file === 'compatible.mp4') {
            abort_unless($profile === 'main', 404);
            $chunks = app(NvrClipEncoder::class)->live($nvr, $channel);
            abort_unless($chunks->valid(), 502, 'Gateway tidak mengirim video.');

            return $this->mp4($chunks);
        }

        return $this->proxy($registry, $path, $file);
    }

    public function recording(string $nvr, int $channel, int $start, int $end, string $session, string $file, Request $request, NvrRegistry $registry): Response|StreamedResponse|JsonResponse
    {
        abort_unless($request->user()->canViewRecordings() && $request->user()->canViewCamera($nvr.'-d'.$channel), 403);
        $row = $registry->find($nvr);
        abort_unless($row['enabled'] && $row['secret'] !== '' && in_array($channel, $row['channels'], true), 404);
        abort_unless($end > $start && $end - $start <= 300 && $end <= now()->timestamp, 404);
        abort_unless(Cache::get('recording:v2:'.$request->user()->id.':'.$session) === [$nvr, $channel, $start, $end], 404);
        if ($file === 'compatible.mp4') {
            $errorKey = 'recording:error:'.$request->user()->id.':'.$session;
            if ($request->boolean('status')) {
                $failure = Cache::get($errorKey);

                return response()->json(is_array($failure) ? $failure : ['message' => $failure])->header('Cache-Control', 'private, no-store');
            }
            Cache::forget($errorKey);
            try {
                $chunks = app(NvrClipEncoder::class)->encode($row, $channel, $start, $end);
                abort_unless($chunks->valid(), 502, 'NVR tidak mengirim video.');
            } catch (HttpExceptionInterface $error) {
                Cache::put($errorKey, [
                    'message' => $error->getMessage(),
                    'retryAfter' => (int) ($error->getHeaders()['Retry-After'] ?? 0),
                ], now()->addMinutes(20));
                throw $error;
            }

            return $this->mp4($chunks, $errorKey);
        }
        $path = NvrRegistry::recordingPath($nvr, $channel, $start, $end, $session);

        return $this->proxy($registry, $path, $file);
    }

    private function mp4(\Generator $chunks, ?string $errorKey = null): StreamedResponse
    {
        return response()->stream(function () use ($chunks, $errorKey): void {
            try {
                foreach ($chunks as $chunk) {
                    echo $chunk;
                    if (PHP_SAPI !== 'cli' && ob_get_level()) {
                        ob_flush();
                    }
                    flush();
                    if (connection_aborted()) {
                        break;
                    }
                }
            } catch (HttpExceptionInterface $error) {
                if ($errorKey !== null) {
                    Cache::put($errorKey, $error->getMessage(), now()->addMinutes(20));
                }
            }
        }, 200, ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Accel-Buffering' => 'no']);
    }

    private function proxy(NvrRegistry $registry, string $path, string $file): Response
    {
        try {
            $upstream = Http::withToken($registry->readSecret())->connectTimeout(2)->timeout(25)
                ->withoutRedirecting()->get('http://127.0.0.1:8898/'.$path.'/'.$file);
        } catch (ConnectionException) {
            return response('Gateway belum tersedia. Jalankan gateway lokal Sentra.', 503);
        }
        if (! $upstream->successful()) {
            if ($file === 'index.m3u8' && str_starts_with($path, 'nvr-')) {
                if ($upstream->status() === 404 && $registry->gatewayMissingLivePath($path)) {
                    return response('Channel belum terdaftar di gateway.', 409);
                }
                if ($upstream->status() === 500) {
                    return response('Gateway gagal membuka profil live ini.', 424);
                }
            }

            return response('Stream belum tersedia. Periksa gateway, akun NVR, channel dan codec.', 502);
        }
        $body = $upstream->body();
        if (str_ends_with($file, '.m3u8')) {
            if (! str_starts_with(ltrim($body), '#EXTM3U')) {
                return response('Format playlist tidak valid.', 502);
            }
            // All URI references must remain relative leaves inside this authorized channel route.
            foreach (preg_split('/\r?\n/', $body) as $line) {
                $line = trim($line);
                $uris = [];
                if ($line !== '' && ! str_starts_with($line, '#')) {
                    $uris[] = $line;
                }
                preg_match_all('/URI="([^"]+)"/', $line, $matches);
                $uris = array_merge($uris, $matches[1]);
                foreach ($uris as $uri) {
                    if (! preg_match('/\A[a-zA-Z0-9_-]+\.(m3u8|mp4|m4s|ts)\z/', $uri)) {
                        return response('Referensi playlist tidak didukung.', 502);
                    }
                }
            }
        }
        $type = str_ends_with($file, '.m3u8') ? 'application/vnd.apple.mpegurl' : (str_ends_with($file, '.ts') ? 'video/mp2t' : 'video/mp4');

        return response($body, 200, ['Content-Type' => $type, 'Cache-Control' => 'private, no-store']);
    }
}
