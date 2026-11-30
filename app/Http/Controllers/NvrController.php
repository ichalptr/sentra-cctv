<?php

namespace App\Http\Controllers;

use App\Support\NvrRecordingIndex;
use App\Support\NvrRegistry;
use App\Support\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class NvrController extends Controller
{
    public function index(Request $request, NvrRegistry $registry): View
    {
        return view('nvrs', ['channels' => $registry->channels($request->user())]);
    }

    public function settings(NvrRegistry $registry): View
    {
        return view('nvr-settings', ['devices' => $registry->administrative()]);
    }

    public function playback(Request $request, NvrRegistry $registry, NvrRecordingIndex $index): View
    {
        $user = $request->user();
        abort_unless($user->canViewRecordings(), 403);
        $channels = collect($registry->channels($user))->keyBy('id');
        $camera = $channels->first();
        if ($request->has('camera')) {
            $camera = $channels->get($request->string('camera')->toString());
            abort_unless($camera, 404);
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
                $groups[] = ['name' => $device['name'], 'items' => $items];
            }
        }

        $period = $camera ? $index->oldest($registry->find($camera['nvr']), $camera['channel']) : null;
        $oldest = isset($period['oldest']) ? CarbonImmutable::createFromTimestamp($period['oldest'], 'Asia/Jakarta') : null;
        $now = CarbonImmutable::now('Asia/Jakarta');
        $url = null;
        $duration = null;
        $warning = null;
        $start = $oldest;
        if ($request->has('start') && $oldest) {
            $value = $request->string('start')->toString();
            $format = strlen($value) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';
            if (! CarbonImmutable::canBeCreatedFromFormat($value, $format)) {
                $warning = 'Waktu mulai tidak valid.';
            } else {
                $chosen = CarbonImmutable::createFromFormat('!'.$format, $value, 'Asia/Jakarta');
                if ($chosen->format($format) !== $value || $chosen->lt($oldest) || $chosen->gte($now)) {
                    $warning = 'Waktu pilihan berada di luar periode. Pilih waktu mulai yang tersedia.';
                } else {
                    $start = $chosen;
                    $end = min($start->timestamp + 300, $now->timestamp);
                    $duration = $end - $start->timestamp;
                    $session = bin2hex(random_bytes(8));
                    Cache::put('recording:v2:'.$user->id.':'.$session, [$camera['nvr'], $camera['channel'], $start->timestamp, $end], now()->addMinutes(20));
                    SecurityAudit::record('playback.requested', $camera['id'].' '.gmdate('Y-m-d H:i:s', $start->timestamp).' UTC');
                    $url = route('nvr.recording', ['nvr' => $camera['nvr'], 'channel' => $camera['channel'],
                        'start' => $start->timestamp, 'end' => $end, 'session' => $session, 'file' => 'index.m3u8']);
                }
            }
        }

        return view('nvr-playback', compact('groups', 'camera', 'period', 'oldest', 'now', 'start', 'url', 'duration', 'warning'));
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

    public function stream(string $nvr, int $channel, string $profile, string $file, Request $request, NvrRegistry $registry): Response
    {
        $row = $registry->find($nvr);
        abort_unless($row['enabled'] && $row['secret'] !== '' && in_array($channel, $row['channels'], true), 404);
        abort_unless($request->user()->canViewCamera($nvr.'-d'.$channel), 403);
        abort_unless(in_array($profile, ['main', 'sub'], true) && preg_match('/\A[a-zA-Z0-9_-]+\.(m3u8|mp4|m4s|ts)\z/', $file), 404);
        $path = $nvr.'-d'.$channel.'-'.$profile;

        return $this->proxy($registry, $path, $file);
    }

    public function recording(string $nvr, int $channel, int $start, int $end, string $session, string $file, Request $request, NvrRegistry $registry): Response
    {
        abort_unless($request->user()->canViewRecordings() && $request->user()->canViewCamera($nvr.'-d'.$channel), 403);
        $row = $registry->find($nvr);
        abort_unless($row['enabled'] && $row['secret'] !== '' && in_array($channel, $row['channels'], true), 404);
        abort_unless($end > $start && $end - $start <= 300 && $end <= now()->timestamp, 404);
        abort_unless(Cache::get('recording:v2:'.$request->user()->id.':'.$session) === [$nvr, $channel, $start, $end], 404);
        $zone = NvrRegistry::recordingTimezone($nvr);
        $path = sprintf('rec-%s-d%d-%s-%s-%s', $nvr, $channel,
            CarbonImmutable::createFromTimestamp($start, $zone)->format('Ymd\THis\Z'),
            CarbonImmutable::createFromTimestamp($end, $zone)->format('Ymd\THis\Z'), $session);

        return $this->proxy($registry, $path, $file);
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
