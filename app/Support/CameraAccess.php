<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class CameraAccess
{
    public static function catalog(): array
    {
        $cameras = [];
        $archiveKeys = DB::table('video_archives')->whereNull('expired_at')->where('record_key', 'like', 'ARC-%')
            ->distinct()->pluck('camera_key');
        foreach ($archiveKeys as $key) {
            $cameras[$key] = $key.' · arsip playback';
        }
        $folder = DB::table('cameras')->where('key', 'CCTV-01')->value('payload');
        if ($folder) {
            $cameras['CCTV-01'] = (json_decode($folder, true)['name'] ?? 'CCTV-01').' · arsip playback';
        }
        foreach (app(NvrRegistry::class)->channels() as $channel) {
            $cameras[$channel['id']] = $channel['name'].' · NVR kantor';
        }

        return $cameras;
    }
}
