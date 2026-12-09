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
        $key = 'record-index:'.NvrRegistry::recordingTimezone($device['id']).':'.hash('sha256', implode('|', [$device['host'], $device['http_port'], $device['username'], $device['secret'], $channel]));
        if ($cached = Cache::get($key)) {
            return $cached;
        }
        try {
            $upper = now()->timestamp;
            $oldest = null;
            // Confirm that the prefix before the candidate is empty even on an unsorted index.
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $candidate = $this->firstMatch($device, $channel, $upper);
                if ($candidate === null) {
                    $result = ['oldest' => $oldest, 'error' => null];
                    Cache::put($key, $result, 45);

                    return $result;
                }
                if ($candidate > $upper) {
                    break;
                }
                $oldest = $candidate;
                $upper = $candidate - 1;
            }
            throw new RuntimeException('NVR belum dapat memastikan batas awal indeks.');
        } catch (ConnectionException) {
            $result = ['oldest' => null, 'error' => 'NVR tidak dapat dijangkau. Periksa koneksi LAN lalu coba lagi.'];
        } catch (RuntimeException $error) {
            $result = ['oldest' => null, 'error' => match ($error->getMessage()) {
                'denied' => 'Akun NVR tidak memiliki akses pencarian rekaman.',
                default => 'Indeks rekaman tidak dapat dibaca dari NVR ini.',
            }];
        }
        Cache::put($key, $result, 15);

        return $result;
    }

    /** @return list<array{start: int, end: int}> */
    public function ranges(array $device, int $channel, int $from, int $until): array
    {
        $zone = NvrRegistry::recordingTimezone($device['id']);
        $cacheKey = 'record-day:'.hash('sha256', implode('|', [$device['host'], $device['http_port'], $device['secret'], $zone, $channel, $from, intdiv($until, 30)]));

        return Cache::remember($cacheKey, 30, function () use ($device, $channel, $zone, $from, $until): array {
            $id = Str::uuid();
            $offset = 0;
            $ranges = [];
            for ($page = 0; $page < 5; $page++) {
                [$items, $more] = $this->search($device, $channel, $from, $until, 100, $offset, $id);
                foreach ($items as $item) {
                    $times = $item->xpath('./*[local-name()="timeSpan"]')[0] ?? null;
                    $start = $this->timestamp((string) ($times?->xpath('./*[local-name()="startTime"]')[0] ?? ''), $zone);
                    $end = $this->timestamp((string) ($times?->xpath('./*[local-name()="endTime"]')[0] ?? ''), $zone);
                    if ($end < $start) {
                        throw new RuntimeException('index');
                    }
                    $start = max($from, $start);
                    $end = min($until, $end);
                    if ($start < $end) {
                        $ranges[] = ['start' => $start, 'end' => $end];
                    }
                }
                if (! $more) {
                    usort($ranges, fn (array $left, array $right): int => $left['start'] <=> $right['start']);
                    $merged = [];
                    foreach ($ranges as $range) {
                        $last = array_key_last($merged);
                        if ($last !== null && $range['start'] <= $merged[$last]['end']) {
                            $merged[$last]['end'] = max($merged[$last]['end'], $range['end']);
                        } else {
                            $merged[] = $range;
                        }
                    }

                    return $merged;
                }
                $offset += count($items);
            }

            throw new RuntimeException('index');
        });
    }

    private function firstMatch(array $device, int $channel, int $upper): ?int
    {
        [$items] = $this->search($device, $channel, null, $upper, 1, 0, Str::uuid());
        if ($items === []) {
            return null;
        }
        $start = (string) ($items[0]->xpath('./*[local-name()="timeSpan"]/*[local-name()="startTime"]')[0] ?? '');

        return $this->timestamp($start, NvrRegistry::recordingTimezone($device['id']));
    }

    /** @return array{list<\SimpleXMLElement>, bool} */
    private function search(array $device, int $channel, ?int $lower, int $upper, int $limit, int $offset, string $id): array
    {
        $track = $channel.'01';
        $zone = NvrRegistry::recordingTimezone($device['id']);
        $begin = $lower === null ? '1970-01-01T00:00:00Z' : CarbonImmutable::createFromTimestamp($lower, $zone)->format('Y-m-d\TH:i:s\Z');
        $end = CarbonImmutable::createFromTimestamp($upper, $zone)->format('Y-m-d\TH:i:s\Z');
        $xml = <<<XML
            <CMSearchDescription>
                <searchID>{$id}</searchID><trackList><trackID>{$track}</trackID></trackList>
                <timeSpanList><timeSpan><startTime>{$begin}</startTime><endTime>{$end}</endTime></timeSpan></timeSpanList>
                <maxResults>{$limit}</maxResults><searchResultPostion>{$offset}</searchResultPostion>
            </CMSearchDescription>
            XML;
        $url = 'http://'.$device['host'].':'.$device['http_port'].'/ISAPI/ContentMgmt/search';
        $response = Http::withDigestAuth($device['username'], Crypt::decryptString($device['secret']))
            ->withoutRedirecting()->withOptions(['proxy' => ''])->connectTimeout(2)->timeout(3)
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
            return [[], false];
        }
        $items = $root->xpath('./*[local-name()="matchList"]/*[local-name()="searchMatchItem"]') ?: [];
        if (! in_array($status, ['MORE', 'OK'], true) || $items === []) {
            throw new RuntimeException('index');
        }
        foreach ($items as $item) {
            if ((string) ($item->xpath('./*[local-name()="trackID"]')[0] ?? '') !== $track) {
                throw new RuntimeException('index');
            }
        }

        return [$items, $status === 'MORE'];
    }

    private function timestamp(string $value, string $zone): int
    {
        if (! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D', $value)) {
            throw new RuntimeException('index');
        }
        $parsed = date_parse($value);
        if ($parsed['warning_count'] || $parsed['error_count']) {
            throw new RuntimeException('index');
        }

        // An explicit numeric offset is authoritative. Only the device's Z convention varies.
        return str_ends_with($value, 'Z')
            ? CarbonImmutable::parse(substr($value, 0, -1), $zone)->timestamp
            : CarbonImmutable::parse($value)->timestamp;
    }
}
