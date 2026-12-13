<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NvrRecordedFiles
{
    public const RETRYABLE_EXPORT_STATUSES = [400, 405, 500];

    private const MAX_BYTES = 1073741824;

    /** Temp handles keep the files alive until FFmpeg exits. */
    public function input(array $device, array $files, int $start): array
    {
        if (! $files || array_sum(array_column($files, 'size')) > self::MAX_BYTES) {
            throw new RuntimeException('Tidak ada rangkaian file berukuran sesuai yang mencakup klip ini.');
        }
        $handles = [];
        $list = "ffconcat version 1.0\n";
        $remaining = self::MAX_BYTES;
        foreach ($files as $file) {
            $sink = tmpfile();
            if (! $sink) {
                throw new RuntimeException('Penyimpanan sementara tidak tersedia.');
            }
            $xml = '<downloadRequest version="1.0" xmlns="http://www.isapi.org/ver20/XMLSchema"><playbackURI>'.htmlspecialchars($file['uri'], ENT_QUOTES | ENT_XML1, 'UTF-8').'</playbackURI></downloadRequest>';
            $url = 'http://'.$device['host'].':'.$device['http_port'].'/ISAPI/ContentMgmt/download';
            $client = Http::withDigestAuth($device['username'], Crypt::decryptString($device['secret']))
                ->withoutRedirecting()->connectTimeout(4)->timeout(180)
                ->withOptions(['proxy' => '', 'progress' => static fn ($total, $received) => max($total, $received) > $remaining]);
            $response = (clone $client)->sink($sink)->withBody($xml, 'application/xml')->post($url);
            if (in_array($response->status(), self::RETRYABLE_EXPORT_STATUSES, true)) {
                $sink = tmpfile();
                if (! $sink) {
                    throw new RuntimeException('Penyimpanan sementara tidak tersedia.');
                }
                $response = $client->sink($sink)->get($url, ['playbackURI' => $file['uri']]);
            }
            $handles[] = $sink;
            if (! $response->ok()) {
                throw new RuntimeException('Ekspor file asli ditolak (HTTP '.$response->status().').');
            }
            $size = fstat($sink)['size'];
            $remaining -= $size;
            rewind($sink);
            $head = fread($sink, 512);
            if ($remaining < 0 || ! (substr($head, 4, 4) === 'ftyp' || str_starts_with($head, "\x00\x00\x01\xba")
                || (isset($head[376]) && $head[0] === 'G' && $head[188] === 'G' && $head[376] === 'G'))) {
                throw new RuntimeException('File asli dari NVR tidak dapat dibaca sebagai video.');
            }
            $path = stream_get_meta_data($sink)['uri'];
            $list .= "file 'file:".str_replace(['\\', "'"], ['/', "'\\''"], $path)."'\nduration ".($file['end'] - $file['start'])."\n";
        }
        $input = ['-protocol_whitelist', 'file', '-format_whitelist', 'concat,mov,mpeg,mpegts'];
        if (count($files) > 1) {
            $manifest = tmpfile();
            if (! $manifest || fwrite($manifest, $list) !== strlen($list)) {
                throw new RuntimeException('Daftar file sementara tidak dapat disimpan.');
            }
            fflush($manifest);
            $handles[] = $manifest;
            $path = stream_get_meta_data($manifest)['uri'];
            array_push($input, '-f', 'concat', '-safe', '0');
        }
        array_push($input, '-ss', (string) ($start - $files[0]['start']), '-i', $path);

        return [$input, $handles];
    }
}
