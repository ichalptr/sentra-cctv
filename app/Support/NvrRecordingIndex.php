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

    public function downloadUri(array $device, int $channel, CarbonImmutable $from, CarbonImmutable $to): ?string
    {
        [$items] = $this->search($device, $channel, $from->timestamp, $to->timestamp, 100, 0, Str::uuid());
        foreach ($items as $item) {
            $uri = trim((string) ($item->xpath('.//*[local-name()="playbackURI"]')[0] ?? ''));
            $parts = parse_url($uri);
            if (($parts['scheme'] ?? '') !== 'rtsp' || ($parts['host'] ?? '') !== $device['host']
                || (int) ($parts['port'] ?? 554) !== (int) $device['rtsp_port']
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
                || ! preg_match('~^/Streaming/tracks/'.$channel.'01/?$~iD', $parts['path'] ?? '')) {
                continue;
            }
            // Rebuild from trusted fields. A file match can span much more than the signed clip.
            parse_str($parts['query'] ?? '', $query);
            $format = is_string($query['starttime'] ?? null) && str_contains($query['starttime'], '-')
                ? 'Y-m-d\TH:i:s\Z' : 'Ymd\THis\Z';
            $start = $from->format($format);
            $end = $to->format($format);
            $base = 'rtsp://'.$device['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').$parts['path'];
            $clip = $base.'?starttime='.$start.'&endtime='.$end;
            if (($query['starttime'] ?? null) === $start && ($query['endtime'] ?? null) === $end
                && is_string($query['name'] ?? null) && preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D', $query['name'])
                && is_string($query['size'] ?? null) && ctype_digit($query['size'])) {
                $clip .= '&name='.$query['name'].'&size='.$query['size'];
            }

            return $clip;
        }

        return null;
    }

    /** Select consecutive native files and preserve the recorder's original download identifiers. */
    public function filesForClip(array $device, int $channel, int $start, int $end): array
    {
        [$items] = $this->search($device, $channel, $start, $end, 100, 0, Str::uuid());
        $zone = NvrRegistry::recordingTimezone($device['id']);
        $files = [];
        foreach ($items as $item) {
            $uri = trim((string) ($item->xpath('.//*[local-name()="playbackURI"]')[0] ?? ''));
            $parts = parse_url($uri);
            if (($parts['scheme'] ?? '') !== 'rtsp' || ($parts['host'] ?? '') !== $device['host']
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
                || (int) ($parts['port'] ?? 554) !== (int) $device['rtsp_port']
                || ! preg_match('~^/Streaming/tracks/'.$channel.'01/?$~iD', $parts['path'] ?? '')) {
                continue;
            }
            parse_str($parts['query'] ?? '', $q);
            if (array_diff(array_keys($q), ['starttime', 'endtime', 'name', 'size'])
                || ! is_string($q['name'] ?? null) || ! preg_match('/^[\w.-]{1,128}$/D', $q['name'])
                || ! is_string($q['size'] ?? null) || ! ctype_digit($q['size']) || (int) $q['size'] <= 0) {
                continue;
            }
            $bounds = [];
            foreach (['starttime', 'endtime'] as $key) {
                $value = $q[$key] ?? null;
                if (! is_string($value)) {
                    continue 2;
                }
                $iso = preg_replace('/^(\d{4})(\d\d)(\d\d)T(\d\d)(\d\d)(\d\d)Z$/iD', '$1-$2-$3T$4:$5:$6Z', $value);
                try {
                    $bounds[] = $this->timestamp(str_replace(' ', 'T', $iso), $zone);
                } catch (RuntimeException) {
                    continue 2;
                }
            }
            [$from, $until] = $bounds;
            if ($from < $end && $until > max($from, $start)) {
                $files[] = ['uri' => $uri, 'start' => $from, 'end' => $until, 'size' => (int) $q['size']];
            }
        }
        usort($files, fn ($a, $b) => $a['start'] <=> $b['start'] ?: $b['end'] <=> $a['end']);
        $selected = [];
        $cursor = $start;
        foreach ($files as $file) {
            if ($file['end'] <= $cursor || $file['start'] > $cursor || ($selected && $file['start'] !== $cursor)) {
                continue;
            }
            $selected[] = $file;
            $cursor = $file['end'];
            if ($cursor >= $end) {
                return $selected;
            }
        }

        return [];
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
