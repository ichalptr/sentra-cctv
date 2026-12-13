<?php

namespace App\Console\Commands;

use App\Support\NvrRegistry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

#[Signature('sentra:cek-live {nvr : Nomor NVR, misalnya 246} {channels* : Nomor channel, misalnya 5 6 7}')]
#[Description('Periksa playlist dan satu segmen substream serta main stream melalui gateway lokal secara bergiliran')]
class CheckNvrLive extends Command
{
    public function handle(NvrRegistry $registry): int
    {
        $id = 'nvr-'.$this->argument('nvr');
        $device = $registry->all()[$id] ?? null;
        $channels = array_unique($this->argument('channels'));
        foreach ($channels as $number) {
            if (! $device || ! $device['enabled'] || $device['secret'] === '' ||
                ! ctype_digit($number) || ! in_array((int) $number, $device['channels'], true)) {
                $this->error('Pilih NVR dan nomor channel yang telah diaktifkan di Sentra.');

                return self::INVALID;
            }
        }

        $this->line('RTSP '.$device['rtsp_port'].' · Uji satu segmen per profil, tanpa menyimpan video.');
        $success = true;
        foreach ($channels as $number) {
            foreach (['sub', 'main'] as $profile) {
                $path = $id.'-d'.(int) $number.'-'.$profile;
                $this->output->write('D'.(int) $number.' '.$profile.'  ');
                [$ok, $description] = $this->checkProfile($registry, $path);
                $this->line($description);
                $success = $success && $ok;
            }
        }

        return $success ? self::SUCCESS : self::FAILURE;
    }

    private function checkProfile(NvrRegistry $registry, string $path): array
    {
        $file = 'index.m3u8';
        $codec = 'codec tidak tercantum';
        $client = Http::withToken($registry->readSecret())->withoutRedirecting()->connectTimeout(2)->timeout(25);
        for ($step = 0; $step < 3; $step++) {
            $stage = $step === 0 ? 'indeks' : (str_ends_with($file, '.m3u8') ? 'playlist' : 'segmen');
            try {
                $response = $client->get('http://127.0.0.1:8898/'.$path.'/'.$file);
            } catch (ConnectionException) {
                return [false, 'Gagal menghubungi gateway atau waktu tunggu habis saat meminta '.$stage];
            }

            if (! $response->successful()) {
                if ($response->status() === 404 && $stage === 'indeks' && $registry->gatewayMissingLivePath($path)) {
                    return [false, 'Channel belum dimuat, jalankan ulang gateway Sentra'];
                }

                return [false, 'HTTP '.$response->status().' dari gateway saat meminta '.$stage];
            }

            $body = $response->body();
            if (! str_ends_with($file, '.m3u8')) {
                if (! str_contains($body, 'mdat') || ! str_contains($body, 'moof')) {
                    return [false, 'Segmen fMP4 tidak dikenali'];
                }

                return [true, 'Segmen diterima · '.$codec];
            }

            if (! str_starts_with(ltrim($body), '#EXTM3U')) {
                return [false, 'Format playlist tidak valid'];
            }
            if (preg_match('/CODECS="[^"]*\b(avc1|avc3|hvc1|hev1)\b/i', $body, $match)) {
                $codec = str_starts_with(strtolower($match[1]), 'avc') ? 'H.264' : 'H.265';
            }
            // Follow only relative filenames belonging to this channel on the local gateway.
            $lines = array_map('trim', explode("\n", $body));
            $playlists = preg_grep('/\A[a-zA-Z0-9_-]+\.m3u8\z/', $lines);
            $segments = preg_grep('/\A[a-zA-Z0-9_-]+\.(mp4|m4s)\z/', $lines);
            if ($segments) {
                $file = end($segments);
            } elseif ($stage === 'indeks' && $playlists) {
                $file = reset($playlists);
            } else {
                return [false, 'Playlist belum memuat segmen yang didukung'];
            }
        }

        return [false, 'Segmen belum diterima'];
    }
}
