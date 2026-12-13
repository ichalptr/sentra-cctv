<?php

namespace App\Http\Controllers;

use App\Support\NvrClipEncoder;
use App\Support\NvrRecordedFiles;
use App\Support\NvrRecordingIndex;
use App\Support\NvrRegistry;
use App\Support\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NvrDownloadController extends Controller
{
    private const PART_SECONDS = 900;

    private const MAX_BYTES = 1073741824;

    public function __construct(private NvrRegistry $registry) {}

    private function camera(Request $request, string $id): array
    {
        $user = $request->user();
        abort_unless($user->canViewRecordings() && $user->canViewCamera($id), 403);
        $camera = collect($this->registry->channels($user))->firstWhere('id', $id);
        abort_unless($camera, 404);

        return $camera;
    }

    public function plan(Request $request, NvrRecordingIndex $index): JsonResponse
    {
        $data = $request->validate([
            'camera' => ['required', 'string', 'max:40'],
            'date' => ['required', 'date_format:Y-m-d'],
            'mode' => ['required', 'in:clip,day'],
            'time' => ['exclude_unless:mode,clip', 'required', 'date_format:H:i:s'],
            'minutes' => ['exclude_unless:mode,clip', 'required', 'integer', 'between:1,1440'],
        ]);
        $camera = $this->camera($request, $data['camera']);
        $device = $this->registry->find($camera['nvr']);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], 'Asia/Jakarta');
        $start = $day->timestamp;
        $midnight = $day->addDay()->timestamp;
        $until = $midnight;
        if ($data['mode'] === 'clip') {
            $start = $day->setTimeFromTimeString($data['time'])->timestamp;
            $until = $start + 60 * (int) $data['minutes'];
            abort_if($until > $midnight, 422, 'Durasi melewati tengah malam. Pilih durasi lebih pendek atau unduh per tanggal.');
        }
        $end = min($until, now()->timestamp);
        abort_if($start >= $end, 422, 'Pilih waktu yang sudah berlalu.');
        try {
            $ranges = $index->ranges($device, $camera['channel'], $start, $end);
        } catch (ConnectionException|RuntimeException) {
            abort(503, 'Indeks rekaman tidak dapat dibaca. Periksa koneksi NVR.');
        }

        $parts = [];
        $seconds = 0;
        $expires = now()->addHours(8);
        foreach ($ranges as $range) {
            $limit = min($range['end'], $end);
            for ($from = max($range['start'], $start); $from < $limit; $from = $to) {
                $to = min($from + self::PART_SECONDS, $limit);
                $seconds += $to - $from;
                $parts[] = [
                    'from' => $day->setTimestamp($from)->format('H:i:s'),
                    'to' => $to === $midnight ? '24:00:00' : $day->setTimestamp($to)->format('H:i:s'),
                    'url' => URL::temporarySignedRoute('nvr.download', $expires, [
                        'camera' => $camera['id'], 'start' => $from, 'end' => $to, 'owner' => $request->user()->id,
                    ]),
                ];
            }
        }
        abort_if(! $parts, 422, 'Tidak ada rekaman pada rentang ini.');

        return response()->json(['parts' => $parts, 'seconds' => $seconds, 'partial' => $seconds < $end - $start || ($data['mode'] === 'clip' && $end < $until)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, string $camera, int $start, int $end): StreamedResponse
    {
        abort_unless($request->integer('owner') === $request->user()->id, 403);
        $item = $this->camera($request, $camera);
        abort_unless($start < $end && $end - $start <= self::PART_SECONDS && $end <= now()->timestamp, 422);
        $device = $this->registry->find($item['nvr']);
        $zone = NvrRegistry::recordingTimezone($item['nvr']);
        $from = CarbonImmutable::createFromTimestamp($start, $zone);
        $to = CarbonImmutable::createFromTimestamp($end, $zone);
        $track = '/Streaming/tracks/'.$item['channel'].'01';
        $times = '?starttime='.$from->format('Ymd\THis\Z').'&endtime='.$to->format('Ymd\THis\Z');
        $host = 'rtsp://'.$device['host'].':'.$device['rtsp_port'];
        $uri = $host.$track.'/'.$times;
        $tooLarge = false;
        $limitTransfer = static function (int $total, int $received) use (&$tooLarge): bool {
            $tooLarge = $tooLarge || max($total, $received) > self::MAX_BYTES;

            return $tooLarge;
        };
        if (PHP_SAPI !== 'cli' && (int) ini_get('max_execution_time') > 0 && function_exists('set_time_limit')) {
            set_time_limit(300);
        }
        $send = static function (string $uri, bool $get = false) use ($device, $limitTransfer): array {
            $file = tmpfile();
            if ($file === false) {
                throw new RuntimeException('storage');
            }
            $url = 'http://'.$device['host'].':'.$device['http_port'].'/ISAPI/ContentMgmt/download';
            $client = Http::withDigestAuth($device['username'], Crypt::decryptString($device['secret']))
                ->withoutRedirecting()->connectTimeout(4)->timeout(240)
                ->withOptions(['proxy' => '', 'sink' => $file, 'progress' => $limitTransfer]);
            $xml = '<downloadRequest version="1.0" xmlns="http://www.isapi.org/ver20/XMLSchema"><playbackURI>'
                .htmlspecialchars($uri, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</playbackURI></downloadRequest>';
            $response = $get ? $client->get($url, ['playbackURI' => $uri]) : $client->withBody($xml, 'application/xml')->post($url);

            return [$response, $file];
        };
        try {
            [$response, $file] = $send($uri);
            if ($response->status() === 400 && ! $tooLarge) {
                $native = app(NvrRecordingIndex::class)->downloadUri($device, $item['channel'], $from, $to);
                $base = (int) $device['rtsp_port'] === 554 ? 'rtsp://'.$device['host'] : $host;
                $uri = $native && $native !== $uri ? $native : $base.$track.$times;
                [$response, $file] = $send($uri);
            }
            if (in_array($response->status(), NvrRecordedFiles::RETRYABLE_EXPORT_STATUSES, true) && ! $tooLarge) {
                [$response, $file] = $send($uri, true);
            }
        } catch (ConnectionException|RuntimeException|\InvalidArgumentException $error) {
            abort_if($tooLarge, 413, 'File melebihi 1 GiB. Pilih durasi lebih pendek.');
            abort_if($error->getMessage() === 'storage', 503, 'Penyimpanan sementara tidak tersedia.');
            abort_if($error->getMessage() === 'denied', 502, 'NVR menolak akses ke indeks rekaman.');
            abort(502, 'Transfer dari NVR gagal. Coba rentang lebih pendek.');
        }
        abort_if(in_array($response->status(), [401, 403], true), 502, 'NVR menolak akses. Periksa izin unduh akun NVR.');
        if (in_array($response->status(), NvrRecordedFiles::RETRYABLE_EXPORT_STATUSES, true) && app(NvrClipEncoder::class)->binary()) {
            ftruncate($file, 0);
            rewind($file);
            foreach (app(NvrClipEncoder::class)->encode($device, $item['channel'], $start, $end) as $chunk) {
                abort_unless(fwrite($file, $chunk) === strlen($chunk), 503, 'Penyimpanan sementara tidak cukup.');
            }
        } elseif (! $response->ok()) {
            rewind($file);
            $body = fread($file, 4096);
            $detail = preg_match('~<subStatusCode>([a-zA-Z0-9_-]{1,64})</subStatusCode>~', $body, $match) ? ' · '.$match[1] : '';
            $help = in_array($response->status(), NvrRecordedFiles::RETRYABLE_EXPORT_STATUSES, true) ? 'Pasang ffmpeg.exe di storage/app/private/bin pada PC Sentra untuk mengunduh melalui RTSP.' : 'Periksa layanan ekspor NVR.';
            abort(502, 'Unduhan ditolak NVR (HTTP '.$response->status().$detail.'). '.$help);
        }
        $size = fstat($file)['size'];
        abort_if($tooLarge || $size > self::MAX_BYTES, 413, 'File melebihi 1 GiB. Pilih durasi lebih pendek.');
        abort_if($size === 0, 502, 'NVR mengirim file kosong. Periksa waktu rekaman.');
        rewind($file);
        $header = fread($file, 512);
        $extension = match (true) {
            substr($header, 4, 4) === 'ftyp' => 'mp4',
            str_starts_with($header, "\x00\x00\x01\xba") => 'mpg',
            isset($header[376]) && $header[0] === 'G' && $header[188] === 'G' && $header[376] === 'G' => 'ts',
            default => null,
        };
        abort_unless($extension, 502, 'NVR tidak mengirim file video yang dikenali untuk rentang ini.');
        $name = $camera.'_'.$from->setTimezone('Asia/Jakarta')->format('Ymd_His').'_'.$to->setTimezone('Asia/Jakarta')->format('His').'_WIB.'.$extension;
        SecurityAudit::record('playback.download', $name);

        return response()->streamDownload(function () use ($file): void {
            rewind($file);
            fpassthru($file);
        }, $name, [
            'Content-Type' => 'application/octet-stream', 'Content-Length' => (string) $size,
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
