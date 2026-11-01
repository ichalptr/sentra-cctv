<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class CameraAccess
{
    public static function catalog(): array
    {
        $cameras = DB::table('cameras')->orderBy('key')->get()->mapWithKeys(function (object $camera): array {
            $payload = json_decode($camera->payload, true);

            return [$camera->key => ($payload['name'] ?? $camera->key).' · rekaman/footage'];
        })->all();
        $cameras['gateway-01'] = 'Kamera kantor 1 · gateway';
        foreach (PublicCameraCatalog::all() as $camera) {
            $cameras['public:'.$camera['id']] = $camera['name'].' · publik';
        }

        return $cameras;
    }
}
