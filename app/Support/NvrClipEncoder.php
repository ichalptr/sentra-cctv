<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class NvrClipEncoder
{
    public function binary(): ?string
    {
        $local = storage_path('app/private/bin/ffmpeg.exe');

        return is_file($local) ? $local : (new ExecutableFinder)->find('ffmpeg');
    }

    /** Read one bounded recording over RTSP and emit fragmented MP4. */
    public function encode(array $device, int $channel, int $start, int $end): Generator
    {
        $binary = $this->binary();
        abort_unless($binary, 503, 'Pasang ffmpeg.exe di storage/app/private/bin pada PC Sentra untuk memproses rekaman ini.');
        $duration = $end - $start;
        abort_unless($duration > 0 && $duration <= 900, 422);
        $zone = NvrRegistry::recordingTimezone($device['id']);
        $stamp = fn (int $time) => CarbonImmutable::createFromTimestamp($time, $zone)->format('Ymd\THis\Z');
        $auth = rawurlencode($device['username']).':'.rawurlencode(Crypt::decryptString($device['secret']));
        $uri = 'rtsp://'.$auth.'@'.$device['host'].':'.$device['rtsp_port'].'/Streaming/tracks/'.$channel.'01?starttime='.$stamp($start).'&endtime='.$stamp($end);
        $process = new Process([$binary, '-nostdin', '-hide_banner', '-loglevel', 'error', '-rtsp_transport', 'tcp',
            '-timeout', '15000000', '-i', $uri, '-t', (string) $duration, '-map', '0:v:0', '-map', '0:a:0?',
            '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-pix_fmt', 'yuv420p',
            '-force_key_frames', 'expr:gte(t,n_forced*2)', '-c:a', 'aac', '-movflags', '+frag_keyframe+empty_moov+default_base_moof',
            '-progress', 'pipe:2', '-f', 'mp4', 'pipe:1']);
        $process->setTimeout($duration * 2 + 45);
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
            set_time_limit($duration * 2 + 60);
        }
        $seconds = 0;
        $total = 0;
        $progress = '';
        try {
            $process->start();
            foreach ($process as $type => $chunk) {
                if ($type === Process::ERR) {
                    $progress = substr($progress.$chunk, -8192);
                    if (preg_match_all('/(?:^|\n)out_time_us=(\d+)\s/', $progress, $values)) {
                        $seconds = max($seconds, (int) end($values[1]) / 1000000);
                    }
                } else {
                    $total += strlen($chunk);
                    if ($total > 1073741824) {
                        throw new RuntimeException('size');
                    }
                    yield $chunk;
                }
            }
            if (! $process->isSuccessful() || $seconds <= 0 || $seconds < $duration - 1) {
                throw new RuntimeException('incomplete');
            }
        } catch (\Throwable $error) {
            // Process exceptions and stderr can include the RTSP credentials.
            abort_if($error->getMessage() === 'size', 413, 'File melebihi 1 GiB. Pilih durasi lebih pendek.');
            abort(502, 'Klip RTSP gagal atau berakhir lebih awal. Periksa playback channel dan waktu ini pada NVR.');
        } finally {
            $process->stop(0);
        }
    }
}
