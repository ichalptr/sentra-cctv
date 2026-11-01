<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CctvStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public function cameras(?User $user = null): array
    {
        $pilot = json_decode(DB::table('workspace_settings')->where('key', 'meva_demo')->value('payload') ?? '{}', true);

        return DB::table('cameras')->orderBy('key')->get()->filter(fn ($r) => ($user === null || $user->canViewCamera($r->key)) && ($r->key !== 'CAM-05' || ($pilot['enabled'] ?? false)))->map(function ($r) use ($user) {
            $c = json_decode($r->payload, true);
            if (! empty($c['video'])) {
                $file = storage_path('app/demo-media/'.basename($c['video']));
                $c['fileUpdatedAt'] = is_file($file) ? Carbon::createFromTimestampUTC(filemtime($file))->toIso8601String() : null;
                $c['video'] = route('media', ['file' => basename($c['video'])]);
            }

            if ($user && ! $user->canViewRecordings()) {
                unset($c['video']);
                $c['restricted'] = true;
            }

            return $c;
        })->values()->all();
    }

    public function recordings(?User $user = null): array
    {
        if ($user && ! $user->canViewRecordings()) {
            return [];
        }
        $legacy = ['CAM-01' => 'REC-ROAD-001', 'CAM-02' => 'REC-002', 'CAM-03' => 'REC-CROWD-003'];
        $records = [];
        foreach ($this->cameras($user) as $index => $c) {
            if (! $c['online'] || ($c['mode'] ?? '') === 'archive') {
                continue;
            }
            $records[] = ['id' => $c['recordId'] ?? $legacy[$c['id']], 'cam' => $index, 'start' => $c['recordedStart'] ?? '08.00', 'date' => $c['recordedDate'] ?? now('Asia/Jakarta')->toDateString(), 'sourceTime' => isset($c['recordedDate']), 'fileUpdatedAt' => $c['fileUpdatedAt'] ?? null, 'protected' => $c['id'] === 'CAM-02'];
        }

        $cameras = $this->cameras($user);
        foreach (DB::table('video_archives')->whereNull('expired_at')->where('record_key', 'like', 'ARC-%')->orderByDesc('file_modified_at')->get() as $archive) {
            $index = array_search($archive->camera_key, array_column($cameras, 'id'), true);
            if ($index === false) {
                continue;
            }
            $records[] = ['id' => $archive->record_key, 'cam' => $index, 'start' => substr($archive->file_modified_at, 11, 8), 'date' => substr($archive->file_modified_at, 0, 10),
                'sourceTime' => true, 'timeBasis' => 'file', 'protected' => app(CctvStorage::class)->protected($archive->record_key),
                'fileUpdatedAt' => Carbon::parse($archive->file_modified_at, 'UTC')->toIso8601String(), 'video' => route('archives.play', $archive->id), 'seconds' => null, 'fileName' => $archive->file_name];
        }

        return $records;
    }

    private function payload($r): array
    {
        $c = json_decode(DB::table('cameras')->where('key', $r->camera_key)->value('payload') ?? '{}', true);

        return ['id' => 'INC-'.str_pad($r->id, 6, '0', STR_PAD_LEFT), 'dbId' => $r->id, 'title' => $r->title, 'camera' => $c['name'], 'date' => $r->date, 'note' => $r->note ?? '', 'record' => $r->record_key, 'protected' => (bool) $r->protected, 'clip' => $r->clip_second !== null ? ['cameraId' => $r->camera_key, 'second' => (float) $r->clip_second] : null];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $s = DB::table('workspace_settings')->pluck('payload', 'key')->map(fn ($v) => json_decode($v, true));
        $publicCamera = config('public-camera.enabled') ? [
            'id' => 'gunung-agung',
            'name' => config('public-camera.name'),
            'zone' => config('public-camera.location'),
            'embedUrl' => config('public-camera.embed_url'),
            'source' => config('public-camera.source_url'),
            'statusUrl' => route('public-camera.status'),
        ] : null;
        $publicCameras = $publicCamera ? [$publicCamera] : [];
        if ($publicCamera) {
            foreach (config('public-camera.additional', []) as $camera) {
                $publicCameras[] = [
                    'id' => $camera['id'], 'name' => $camera['name'], 'zone' => config('public-camera.location'),
                    'embedUrl' => 'https://atcs.denpasarkota.go.id/stream/'.$camera['stream'].'/',
                    'source' => config('public-camera.source_url'), 'statusUrl' => route('public-camera.status', ['camera' => $camera['id']]),
                ];
            }
        }
        $storage = app(CctvStorage::class);
        $cameraSetup = $s['camera_setup'] ?? ['enabled' => false, 'name' => 'Kamera 1', 'location' => '', 'player_url' => ''];
        $publicCameras = array_values(array_filter($publicCameras, fn ($camera) => $user->canViewCamera('public:'.$camera['id'])));
        $publicCamera = $publicCameras[0] ?? null;
        if (! $user->canViewCamera('gateway-01')) {
            $cameraSetup = ['enabled' => false, 'player_url' => ''];
        }
        $incidents = DB::table('incidents')->latest('id')->get()->filter(fn ($row) => $user->canViewCamera($row->camera_key))->map(function ($row) use ($user) {
            $incident = $this->payload($row);
            if (! $user->canViewRecordings()) {
                $incident['record'] = null;
                $incident['clip'] = null;
            }

            return $incident;
        })->values()->all();
        $boot = ['permissions' => ['manage' => $user->isAdministrator(), 'recordings' => $user->canViewRecordings()], 'storage' => $user->isAdministrator() ? $storage->status() : null, 'cameraSetup' => $cameraSetup, 'cameras' => $this->cameras($user), 'publicCamera' => $publicCamera, 'publicCameras' => $publicCameras, 'records' => $this->recordings($user), 'incidents' => $incidents, 'policy' => $user->isAdministrator() ? ($s['policy'] ?? null) : null, 'settings' => $user->isAdministrator() ? ($s['settings'] ?? []) : [],
            'urls' => ['storageStatus' => route('storage.status'), 'storageConfigure' => route('storage.configure'), 'storageRun' => route('storage.run'), 'restoreTest' => route('storage.restore', ['id' => '__ID__']), 'cameraSetup' => route('camera-setup.save'), 'incidents' => route('incidents.store'), 'protect' => route('incidents.protect', ['id' => '__ID__']), 'policy' => route('policy.save'), 'settings' => route('settings.save')]];

        return response()->view('dashboard', compact('boot'))->header('Cache-Control', 'no-store');
    }

    public function storeIncident(Request $r)
    {
        $cams = $this->cameras($r->user());
        $d = $r->validate(['title' => ['required', 'string', 'max:120'], 'camera' => ['required', Rule::in(array_column($cams, 'name'))], 'date' => ['required', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:1000'], 'record' => ['nullable', 'string', 'max:80'], 'clip' => ['nullable', 'array:cameraId,second'], 'clip.cameraId' => ['required_with:clip', 'string'], 'clip.second' => ['required_with:clip', 'numeric', 'min:0', 'max:86400']]);
        $c = collect($cams)->firstWhere('name', $d['camera']);
        if (! empty($d['record'])) {
            $record = collect($this->recordings($r->user()))->firstWhere('id', $d['record']);
            abort_unless($record && $cams[$record['cam']]['id'] === $c['id'], 422, 'Rekaman tidak tersedia untuk kamera ini.');
        }
        if (! empty($d['clip'])) {
            $record = collect($this->recordings($r->user()))->firstWhere('id', $d['record'] ?? '');
            abort_unless($c['online'] && $record && $cams[$record['cam']]['id'] === $c['id'] && $d['clip']['cameraId'] === $c['id'] && $d['clip']['second'] <= ($c['seconds'] ?? 0), 422, 'Posisi rekaman tidak valid.');
        }
        $id = DB::table('incidents')->insertGetId(['user_id' => $r->user()->id, 'camera_key' => $c['id'], 'title' => $d['title'], 'date' => $d['date'], 'note' => $d['note'] ?? '', 'record_key' => $d['record'] ?? null, 'clip_second' => $d['clip']['second'] ?? null, 'protected' => true, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json($this->payload(DB::table('incidents')->find($id)), 201);
    }

    public function protect(int $id, Request $request)
    {
        $incident = DB::table('incidents')->find($id);
        abort_unless($incident && $request->user()->canViewCamera($incident->camera_key), 404);
        DB::table('incidents')->where('id', $id)->update(['protected' => true, 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function policy(Request $r)
    {
        $d = $r->validate(['retention' => ['required', Rule::in([7, 14, 30, 60, 90])], 'backupRetention' => ['required', Rule::in([30, 60, 90])], 'destination' => ['required', 'string', 'max:100'], 'schedule' => ['required', 'date_format:H:i']]);

        return $this->saveSetting('policy', $d);
    }

    public function settings(Request $r)
    {
        $d = $r->validate(['server' => ['required', 'url:https', 'max:250'], 'location' => ['nullable', 'string', 'max:80']]);
        abort_if(parse_url($d['server'], PHP_URL_USER) !== null || parse_url($d['server'], PHP_URL_PASS) !== null, 422, 'Jangan simpan kredensial dalam URL.');

        return $this->saveSetting('settings', $d);
    }

    private function saveSetting(string $k, array $d)
    {
        DB::table('workspace_settings')->updateOrInsert(['key' => $k], ['payload' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function media(string $file, Request $request)
    {
        abort_unless($request->user()->canViewRecordings(), 403);
        $allowed = array_map(fn ($c) => basename($c['video'] ?? ''), $this->cameras($request->user()));
        abort_unless(preg_match('/\A[a-z0-9-]+\.mp4\z/', $file) && in_array($file, $allowed, true), 404);

        return response()->file(storage_path('app/demo-media/'.$file), ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store']);
    }
}
