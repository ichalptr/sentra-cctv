<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NvrRegistry
{
    public const HOSTS = ['244', '251', '254', '150', '245', '200', '246', '249', '250'];

    private const CUSTOM_HTTP_PORTS = ['246' => 8022, '249' => 8017, '250' => 8001];

    private const CUSTOM_RTSP_PORTS = ['246' => 8023, '249' => 8018];

    /** H.264 main segments verified when substream startup failed on 14 December 2026. */
    private const MAIN_FIRST = [
        'nvr-246' => [5, 6, 7, 11, 12, 14],
        'nvr-249' => [1, 2],
    ];

    // Verified against each recorder's clock and recording index on the office LAN.
    // These recorders label local wall time with Z in both ISAPI searches and RTSP playback.
    public static function recordingTimezone(string $id): string
    {
        return in_array($id, ['nvr-244', 'nvr-251', 'nvr-150', 'nvr-200'], true) ? 'Asia/Jakarta' : 'UTC';
    }

    public function all(): array
    {
        $rows = [];
        $keys = array_map(fn ($suffix) => 'nvr-'.$suffix, self::HOSTS);
        $settings = DB::table('workspace_settings')->whereIn('key', $keys)->pluck('payload', 'key');
        foreach (self::HOSTS as $suffix) {
            $id = 'nvr-'.$suffix;
            $saved = json_decode($settings[$id] ?? '{}', true);
            $rows[$id] = array_replace([
                'id' => $id, 'host' => '10.10.20.'.$suffix, 'name' => 'NVR '.$suffix,
                'model' => match ($suffix) {
                    '150' => 'DS-7732NXI-K4',
                    '246', '249', '250' => 'DS-7716NI-E4',
                    default => 'DS-7616NI-Q2',
                },
                'http_port' => self::CUSTOM_HTTP_PORTS[$suffix] ?? 80, 'rtsp_port' => self::CUSTOM_RTSP_PORTS[$suffix] ?? 554, 'username' => '', 'secret' => '',
                'channels' => [1], 'enabled' => false, 'configured' => false,
            ], $saved);
        }

        return $rows;
    }

    public function find(string $id): array
    {
        return $this->all()[$id] ?? abort(404);
    }

    public function save(string $id, array $data): void
    {
        $row = $this->find($id);
        $row = array_replace($row, array_intersect_key($data, array_flip(['name', 'http_port', 'rtsp_port', 'username', 'channels', 'enabled'])));
        if (! empty($data['password'])) {
            $row['secret'] = Crypt::encryptString($data['password']);
        }
        $row['channels'] = array_values(array_unique(array_map('intval', $row['channels'])));
        sort($row['channels']);
        $row['configured'] = true;
        DB::table('workspace_settings')->upsert([
            ['key' => $id, 'payload' => json_encode($row, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()],
        ], ['key'], ['payload', 'updated_at']);
    }

    public function reset(string $id): void
    {
        $this->find($id);
        DB::table('workspace_settings')->where('key', $id)->delete();
    }

    public function administrative(): array
    {
        $labels = $this->labels();

        return array_values(array_map(function (array $row) use ($labels): array {
            $row['labels'] = $labels[$row['id']] ?? [];
            $row['has_password'] = $row['secret'] !== '';
            unset($row['secret']);

            return $row;
        }, $this->all()));
    }

    public function hiddenAreas(): array
    {
        return DB::table('workspace_settings')->where('key', 'like', 'live-hide-area:%')->pluck('key')
            ->map(fn ($key) => Str::after($key, 'live-hide-area:'))->all();
    }

    public function setAreaButton(string $area, bool $visible): void
    {
        $key = 'live-hide-area:'.mb_strtolower(Str::squish($area));
        if ($visible) {
            DB::table('workspace_settings')->where('key', $key)->delete();
        } else {
            DB::table('workspace_settings')->insertOrIgnore(['key' => $key, 'payload' => 'true', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function labels(): array
    {
        $labels = [];
        foreach (DB::table('workspace_settings')->where('key', 'like', 'labels-nvr-%')->pluck('payload', 'key') as $key => $payload) {
            $labels[Str::after($key, 'labels-')] = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        }

        return $labels;
    }

    public function saveLabels(string $id, array $labels): void
    {
        $clean = $this->labels()[$id] ?? [];
        foreach ($labels as $number => $row) {
            $name = Str::squish($row['name'] ?? '');
            $area = Str::squish($row['area'] ?? '');
            if ($name !== '' || $area !== '') {
                $clean[$number] = compact('name', 'area');
            } else {
                unset($clean[$number]);
            }
        }
        DB::table('workspace_settings')->upsert([
            ['key' => 'labels-'.$id, 'payload' => json_encode($clean, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()],
        ], ['key'], ['payload', 'updated_at']);
    }

    public function channels(?User $user = null): array
    {
        $channels = [];
        $labels = $this->labels();
        foreach ($this->all() as $nvr) {
            if (! $nvr['enabled'] || $nvr['secret'] === '') {
                continue;
            }
            foreach ($nvr['channels'] as $channel) {
                $key = $nvr['id'].'-d'.$channel;
                if ($user && ! $user->canViewCamera($key)) {
                    continue;
                }
                $label = $labels[$nvr['id']][$channel] ?? [];
                $area = $label['area'] ?? '';
                $alias = $label['name'] ?? '';
                $source = $nvr['name'].' · D'.$channel;
                $name = implode(' · ', array_unique(array_filter([$alias, $area, $source], fn (string $text): bool => $text !== '')));
                $channels[] = ['id' => $key, 'nvr' => $nvr['id'], 'name' => $name, 'area' => $area, 'alias' => $alias,
                    'nvrName' => $nvr['name'], 'channel' => $channel,
                    'gridMain' => in_array($channel, self::MAIN_FIRST[$nvr['id']] ?? [], true),
                    'url' => route('nvr.stream', ['nvr' => $nvr['id'], 'channel' => $channel, 'profile' => 'sub', 'file' => 'index.m3u8']),
                    'compatibleUrl' => route('nvr.stream', ['nvr' => $nvr['id'], 'channel' => $channel, 'profile' => 'main', 'file' => 'compatible.mp4']),
                    'mainUrl' => route('nvr.stream', ['nvr' => $nvr['id'], 'channel' => $channel, 'profile' => 'main', 'file' => 'index.m3u8'])];
            }
        }

        return $channels;
    }

    public static function recordingPath(string $nvr, int $channel, int $start, int $end, string $session): string
    {
        $zone = self::recordingTimezone($nvr);

        return sprintf('rec-%s-d%d-%s-%s-%s', $nvr, $channel,
            CarbonImmutable::createFromTimestamp($start, $zone)->format('Ymd\THis\Z'),
            CarbonImmutable::createFromTimestamp($end, $zone)->format('Ymd\THis\Z'), $session);
    }

    public function readSecret(): string
    {
        $value = DB::table('workspace_settings')->where('key', 'nvr_gateway_secret')->value('payload');
        if ($value === null) {
            DB::table('workspace_settings')->insertOrIgnore(['key' => 'nvr_gateway_secret', 'payload' => Crypt::encryptString(Str::random(48)), 'created_at' => now(), 'updated_at' => now()]);
            $value = DB::table('workspace_settings')->where('key', 'nvr_gateway_secret')->value('payload');
        }

        return Crypt::decryptString($value);
    }

    public function gatewayMissingLivePath(string $path): bool
    {
        // RunNvrGateway writes JSON. An unreadable or partial file cannot prove a stale gateway.
        $configuration = Storage::disk('local')->get('nvr-gateway/mediamtx.yml');
        $paths = json_decode($configuration ?? '', true)['paths'] ?? null;

        return is_array($paths) && ! isset($paths[$path]);
    }

    public function gatewayConfiguration(): string
    {
        $paths = [];
        foreach ($this->all() as $nvr) {
            if (! $nvr['enabled'] || $nvr['secret'] === '') {
                continue;
            }
            $auth = rawurlencode($nvr['username']).':'.rawurlencode(Crypt::decryptString($nvr['secret']));
            foreach ($nvr['channels'] as $channel) {
                foreach (['main' => '01', 'sub' => '02'] as $profile => $suffix) {
                    $paths[$nvr['id'].'-d'.$channel.'-'.$profile] = [
                        'source' => 'rtsp://'.$auth.'@'.$nvr['host'].':'.$nvr['rtsp_port'].'/Streaming/Channels/'.$channel.$suffix,
                        'rtspTransport' => 'tcp', 'sourceOnDemand' => true,
                        'sourceOnDemandStartTimeout' => '20s', 'sourceOnDemandCloseAfter' => '10s', 'record' => false,
                    ];
                }
                $pattern = '~^rec-'.$nvr['id'].'-d'.$channel.'-([0-9]{8}T[0-9]{6}Z)-([0-9]{8}T[0-9]{6}Z)-[a-f0-9]{16}$';
                $paths[$pattern] = [
                    'source' => 'rtsp://'.$auth.'@'.$nvr['host'].':'.$nvr['rtsp_port'].'/Streaming/tracks/'.$channel.'01/?starttime=$G1&endtime=$G2',
                    'rtspTransport' => 'tcp', 'sourceOnDemand' => true,
                    'sourceOnDemandStartTimeout' => '20s', 'sourceOnDemandCloseAfter' => '5s', 'record' => false,
                ];
            }
        }

        // JSON is a YAML subset; encoding avoids configuration injection through credentials.
        return json_encode([
            'logLevel' => 'error', 'logDestinations' => ['stdout'], 'api' => false, 'metrics' => false,
            'pprof' => false, 'playback' => false, 'rtsp' => false, 'rtmp' => false, 'webrtc' => false,
            'srt' => false, 'moq' => false, 'hls' => true, 'hlsAddress' => '127.0.0.1:8898',
            'hlsVariant' => 'fmp4', 'hlsSegmentCount' => 4, 'hlsSegmentDuration' => '2s',
            'hlsAlwaysRemux' => false, 'hlsMuxerCloseAfter' => '15s',
            // Laravel is the trusted local proxy; it authorizes every playlist and segment.
            'hlsCDNSecret' => $this->readSecret(),
            'authMethod' => 'internal', 'authInternalUsers' => [[
                'user' => 'sentra', 'pass' => $this->readSecret(), 'ips' => ['127.0.0.1'],
                'permissions' => [['action' => 'read', 'path' => '']],
            ]], 'paths' => (object) $paths,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
