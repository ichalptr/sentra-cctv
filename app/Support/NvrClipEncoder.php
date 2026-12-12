<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
            set_time_limit($duration * 2 + 240);
        }
        $fileReason = 'Indeks tidak memberikan file yang mencakup waktu ini.';
        $emitted = false;
        try {
            $files = app(NvrRecordingIndex::class)->filesForClip($device, $channel, $start, $end);
            if ($files) {
                [$input, $handles] = app(NvrRecordedFiles::class)->input($device, $files, $start);
                foreach ($this->convert($binary, $input, $duration) as $chunk) {
                    $emitted = true;
                    yield $chunk;
                }

                return;
            }
        } catch (HttpExceptionInterface $error) {
            if ($emitted || $error->getStatusCode() === 413) {
                throw $error;
            }
            $fileReason = 'Dekode file asli gagal.';
        } catch (\Illuminate\Http\Client\ConnectionException) {
            $fileReason = 'Koneksi ekspor file asli terputus.';
        } catch (RuntimeException $error) {
            // Only relay messages created locally; HTTP and process errors may contain secrets.
            if (preg_match('/^Ekspor file asli ditolak \(HTTP (\d{3})\)\.$/D', $error->getMessage(), $match)) {
                $fileReason = $match[0];
                abort_if(in_array($match[1], ['401', '403'], true), 502, $fileReason);
            } elseif ($error->getMessage() === 'denied') {
                abort(502, 'NVR menolak izin membaca indeks file rekaman.');
            } else {
                $fileReason = 'File asli tidak dapat disiapkan dari indeks NVR.';
            }
        } finally {
            unset($handles);
        }
        $zone = NvrRegistry::recordingTimezone($device['id']);
        $stamp = fn (int $time) => CarbonImmutable::createFromTimestamp($time, $zone)->format('Ymd\THis\Z');
        $auth = rawurlencode($device['username']).':'.rawurlencode(Crypt::decryptString($device['secret']));
        $uri = 'rtsp://'.$auth.'@'.$device['host'].':'.$device['rtsp_port'].'/Streaming/tracks/'.$channel.'01?starttime='.$stamp($start).'&endtime='.$stamp($end);
        try {
            yield from $this->convert($binary, ['-rtsp_transport', 'tcp', '-timeout', '15000000', '-i', $uri], $duration);
        } catch (HttpExceptionInterface $error) {
            abort($error->getStatusCode(), $fileReason.' '.$error->getMessage());
        }
    }

    private function convert(string $binary, array $input, int $duration): Generator
    {
        $process = new Process([$binary, '-nostdin', '-hide_banner', '-loglevel', 'error', ...$input,
            '-t', (string) $duration, '-map', '0:v:0', '-map', '0:a:0?',
            '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-pix_fmt', 'yuv420p', '-bf', '0',
            '-force_key_frames', 'expr:gte(t,n_forced*2)', '-c:a', 'aac', '-movflags', '+frag_keyframe+empty_moov+default_base_moof',
            '-progress', 'pipe:2', '-f', 'mp4', 'pipe:1']);
        $process->setTimeout($duration * 2 + 45);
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
            $reason = match (true) {
                (bool) preg_match('/method (DESCRIBE|SETUP|PLAY) failed:\s*(\d{3})/i', $progress, $m) => 'NVR menolak RTSP '.strtoupper($m[1]).' ('.$m[2].').',
                str_contains($progress, '401 Unauthorized') => 'NVR menolak autentikasi RTSP (401).',
                stripos($progress, 'timed out') !== false || $error instanceof \Symfony\Component\Process\Exception\ProcessTimedOutException => 'Waktu tunggu FFmpeg habis.',
                stripos($progress, 'connection refused') !== false => 'Port RTSP menolak koneksi.',
                str_contains($progress, 'Unknown encoder') => 'Encoder H.264 tidak tersedia pada FFmpeg server.',
                $seconds > 0 => sprintf('FFmpeg menghasilkan %.1f dari %d detik yang diminta.', $seconds, $duration),
                default => 'FFmpeg tidak menghasilkan frame video (exit '.($process->getExitCode() ?? 'tidak tersedia').').',
            };
            abort(502, $reason);
        } finally {
            $process->stop(0);
        }
    }
}
