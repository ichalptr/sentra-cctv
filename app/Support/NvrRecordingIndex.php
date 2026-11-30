<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class NvrRecordingIndex
{
    public function oldest(array $device, int $channel): array
    {
        $key = 'record-index:'.hash('sha256', implode('|', [$device['host'], $device['http_port'], $device['username'], $device['secret'], $channel]));
        try {
            return Cache::remember($key, 45, function () use ($device, $channel) {
                $upper = now()->timestamp;
                $oldest = null;
                // Confirm that the prefix before the candidate is empty even on an unsorted index.
                for ($attempt = 0; $attempt < 8; $attempt++) {
                    $candidate = $this->firstMatch($device, $channel, $upper);
                    if ($candidate === null) {
                        return ['oldest' => $oldest, 'error' => null];
                    }
                    if ($candidate > $upper) {
                        break;
                    }
                    $oldest = $candidate;
                    $upper = $candidate - 1;
                }
                throw new RuntimeException('NVR belum dapat memastikan batas awal indeks.');
            });
        } catch (ConnectionException) {
            return ['oldest' => null, 'error' => 'NVR tidak dapat dijangkau. Periksa koneksi LAN lalu coba lagi.'];
        } catch (RuntimeException $error) {
            return ['oldest' => null, 'error' => match ($error->getMessage()) {
                'denied' => 'Akun NVR tidak memiliki akses pencarian rekaman.',
                default => 'Indeks rekaman tidak dapat dibaca dari NVR ini.',
            }];
        }
    }

    private function firstMatch(array $device, int $channel, int $upper): ?int
    {
        $track = $channel.'01';
        $end = gmdate('Y-m-d\TH:i:s\Z', $upper);
        $id = Str::uuid();
        $xml = <<<XML
            <CMSearchDescription>
                <searchID>{$id}</searchID><trackList><trackID>{$track}</trackID></trackList>
                <timeSpanList><timeSpan><startTime>1970-01-01T00:00:00Z</startTime><endTime>{$end}</endTime></timeSpan></timeSpanList>
                <maxResults>1</maxResults><searchResultPostion>0</searchResultPostion>
            </CMSearchDescription>
            XML;
        $url = 'http://'.$device['host'].':'.$device['http_port'].'/ISAPI/ContentMgmt/search';
        $response = Http::withDigestAuth($device['username'], Crypt::decryptString($device['secret']))
            ->withoutRedirecting()->withOptions(['proxy' => ''])->connectTimeout(2)->timeout(5)
            ->withBody($xml, 'application/xml')->post($url);
        if (! $response->successful()) {
            throw new RuntimeException(in_array($response->status(), [401, 403], true) ? 'denied' : 'index');
        }
        $root = @simplexml_load_string($response->body(), \SimpleXMLElement::class, LIBXML_NONET);
        if ($root === false || $root->getName() !== 'CMSearchResult') {
            throw new RuntimeException('index');
        }
        $status = strtoupper(trim((string) ($root->xpath('./*[local-name()="responseStatusStrg"]')[0] ?? '')));
        $count = (string) ($root->xpath('./*[local-name()="numOfMatches"]')[0] ?? '');
        if (in_array($status, ['NO MATCHES', 'OK'], true) && $count === '0') {
            return null;
        }
        $item = $root->xpath('./*[local-name()="matchList"]/*[local-name()="searchMatchItem"]')[0] ?? null;
        if (! in_array($status, ['MORE', 'OK'], true) || $item === null || (string) ($item->xpath('./*[local-name()="trackID"]')[0] ?? '') !== $track) {
            throw new RuntimeException('index');
        }
        $start = (string) ($item->xpath('./*[local-name()="timeSpan"]/*[local-name()="startTime"]')[0] ?? '');
        if (! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D', $start)) {
            throw new RuntimeException('index');
        }

        return CarbonImmutable::parse($start)->timestamp;
    }
}
