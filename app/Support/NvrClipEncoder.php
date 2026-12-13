<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class NvrClipEncoder
{
    public function binary(): ?string
    {
        $local = storage_path('app/private/bin/ffmpeg.exe');

        return is_file($local) ? $local : (new ExecutableFinder)->find('ffmpeg');
    }

    public function live(string $nvr, int $channel): Generator
    {
        $binary = $this->binary();
        abort_unless($binary, 503, 'FFmpeg belum tersedia pada server Sentra.');
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
            set_time_limit(990);
        }

        yield from $this->gateway($binary, $nvr.'-d'.$channel.'-main', 900, true);
    }

    private function gateway(string $binary, string $path, int $duration, bool $live = false): Generator
    {
        $secret = app(NvrRegistry::class)->readSecret();
        abort_unless(preg_match('/\A[a-zA-Z0-9-]+\z/', $path) && ctype_alnum($secret), 502, 'Konfigurasi gateway tidak valid.');
        // Send the local gateway token on stdin, keeping it out of the process arguments.
        $manifest = "ffconcat version 1.0\nfile 'http://127.0.0.1:8898/".$path."/index.m3u8'\n"
            ."option headers 'Authorization: Bearer ".$secret."'\noption rw_timeout 25000000\n"
            .'option live_start_index '.($live ? -2 : 0)."\n";
        $input = ['-protocol_whitelist', 'pipe,http,tcp', '-f', 'concat', '-safe', '0', '-i', 'pipe:0'];

        yield from $this->convert($binary, $input, $duration, $manifest, $live);
    }

    /** Read a bounded recording and emit fragmented MP4. */
    public function encode(array $device, int $channel, int $start, int $end): Generator
    {
        $binary = $this->binary();
        abort_unless($binary, 503, 'Pasang ffmpeg.exe di storage/app/private/bin pada PC Sentra untuk memproses rekaman ini.');
        $duration = $end - $start;
        abort_unless($duration > 0 && $duration <= 900, 422);
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
            set_time_limit($duration * 2 + 240);
        }
        $emitted = false;
        try {
            // A new path starts at the requested time even when the browser has consumed part of the first playlist.
            $path = NvrRegistry::recordingPath($device['id'], $channel, $start, $end, bin2hex(random_bytes(8)));
            foreach ($this->gateway($binary, $path, $duration) as $chunk) {
                $emitted = true;
                yield $chunk;
            }

            return;
        } catch (HttpExceptionInterface $error) {
            if ($emitted || $error->getStatusCode() === 413) {
                throw $error;
            }
            $gatewayReason = 'Gateway: '.$error->getMessage();
        }
        $files = [];
        $fileReason = 'Indeks tidak memberikan file yang mencakup waktu ini.';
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
        } catch (ConnectionException) {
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
        $base = 'rtsp://'.$auth.'@'.$device['host'].':'.$device['rtsp_port'].'/Streaming/tracks/'.$channel.'01/?starttime=';
        $input = static fn (int $from) => ['-rtsp_transport', 'tcp', '-timeout', '15000000', '-i', $base.$stamp($from).'&endtime='.$stamp($end)];
        // If the recorder cannot start mid-stream, allow a short lead-in within the same indexed file.
        // Keep -ss after -i so FFmpeg decodes and discards that lead-in before emitting the signed interval.
        $lead = min(8, $start - ($files[0]['start'] ?? $start));
        $retry = $lead > 0 ? [...$input($start - $lead), '-ss', (string) $lead] : null;
        try {
            yield from $this->convert($binary, $input($start), $duration, retryInput: $retry);
        } catch (HttpExceptionInterface $error) {
            if (isset($error->getHeaders()['Retry-After'])) {
                throw $error;
            }
            abort($error->getStatusCode(), $gatewayReason.' '.$fileReason.' RTSP: '.$error->getMessage());
        }
    }

    private function convert(string $binary, array $input, int $duration, ?string $manifest = null, bool $live = false, ?array $retryInput = null): Generator
    {
        $process = new Process([$binary, '-nostdin', '-hide_banner', '-loglevel', 'error', ...$input,
            '-t', (string) $duration, '-map', '0:v:0', '-map', '0:a:0?',
            '-c:v', 'libx264', '-preset', $live ? 'ultrafast' : 'veryfast', '-threads', '2', '-pix_fmt', 'yuv420p', '-bf', '0',
            '-force_key_frames', 'expr:gte(t,n_forced*2)', '-c:a', 'aac', '-movflags', '+frag_keyframe+empty_moov+default_base_moof',
            '-progress', 'pipe:2', '-f', 'mp4', 'pipe:1']);
        $process->setInput($manifest);
        $process->setTimeout($duration * 2 + 45);
        $process->setIdleTimeout(60);
        $seconds = 0;
        $total = 0;
        $progress = '';
        $pending = '';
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
                    if (! $live && $total > 1073741824) {
                        throw new RuntimeException('size');
                    }
                    // An empty MP4 header alone must not commit the response or block another source.
                    if ($pending !== null) {
                        $pending .= $chunk;
                        if (! str_contains($pending, 'mdat')) {
                            if (strlen($pending) > 1048576) {
                                throw new RuntimeException('invalid header');
                            }

                            continue;
                        }
                        $chunk = $pending;
                        $pending = null;
                    }
                    yield $chunk;
                }
            }
            if ($pending !== null || ! $process->isSuccessful() || $seconds <= 0 || $seconds < $duration - 1) {
                throw new RuntimeException('incomplete');
            }
        } catch (\Throwable $error) {
            // Process exceptions and stderr can include the RTSP credentials.
            abort_if($error->getMessage() === 'size', 413, 'File melebihi 1 GiB. Pilih durasi lebih pendek.');
            if (preg_match('/method (OPTIONS|DESCRIBE|SETUP|PLAY) failed:\s*453\b/i', $progress, $method)) {
                // Allow the previous gateway muxer (15s) and recording source (5s) to close.
                abort(503, 'Bandwidth NVR tidak mencukupi untuk sesi baru (RTSP '.strtoupper($method[1]).' 453). Tutup tayangan lain yang tidak digunakan.', ['Retry-After' => '22']);
            }
            // Never switch sources after releasing a fragment, or retry permission and transport failures.
            if ($retryInput !== null && $pending !== null && $process->isTerminated() && $this->canRetryPosition($progress)) {
                yield from $this->convert($binary, $retryInput, $duration);

                return;
            }
            $reason = match (true) {
                (bool) preg_match('/method (OPTIONS|DESCRIBE|SETUP|PLAY) failed:\s*(\d{3})/i', $progress, $m) => 'NVR menolak RTSP '.strtoupper($m[1]).' ('.$m[2].').',
                (bool) preg_match('/(?:HTTP error|Server returned)\s+(\d{3})/i', $progress, $m) => 'Sumber video mengembalikan HTTP '.$m[1].'.',
                str_contains($progress, '401 Unauthorized') => 'NVR menolak autentikasi RTSP (401).',
                stripos($progress, 'timed out') !== false || $error instanceof ProcessTimedOutException => 'Waktu tunggu FFmpeg habis.',
                stripos($progress, 'connection refused') !== false => 'Sumber menolak koneksi.',
                str_contains($progress, 'Unknown encoder') => 'Encoder H.264 tidak tersedia pada FFmpeg server.',
                str_contains($progress, 'Could not find codec parameters') => 'FFmpeg tidak dapat membaca parameter codec rekaman.',
                str_contains($progress, 'matches no streams') => 'Sumber tidak memuat track video.',
                str_contains($progress, 'Invalid data found') => 'Format sumber tidak dikenali FFmpeg.',
                str_contains($progress, 'Invalid argument') => 'FFmpeg menolak parameter atau format sumber.',
                $seconds > 0 => sprintf('FFmpeg menghasilkan %.1f dari %d detik yang diminta.', $seconds, $duration),
                default => 'FFmpeg tidak menghasilkan frame video (exit '.($process->getExitCode() ?? 'tidak tersedia').').',
            };
            abort(502, $reason);
        } finally {
            $process->stop(0);
        }
    }

    private function canRetryPosition(string $progress): bool
    {
        if (preg_match('/method \w+ failed:\s*(\d{3})/i', $progress, $match)) {
            return $match[1] === '457';
        }
        if (preg_match('/Unauthorized|Forbidden|Server returned|timed out|connection refused|Unknown encoder/i', $progress)) {
            return false;
        }

        return (bool) preg_match('/Invalid argument|Invalid data found|Could not find codec parameters|matches no streams/i', $progress);
    }
}
