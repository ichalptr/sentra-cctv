<?php

namespace App\Support;

class CameraAccess
{
    public static function catalog(): array
    {
        $cameras = [];
        foreach (app(NvrRegistry::class)->channels() as $channel) {
            $cameras[$channel['id']] = $channel['name'].' · NVR kantor';
        }

        return $cameras;
    }
}
