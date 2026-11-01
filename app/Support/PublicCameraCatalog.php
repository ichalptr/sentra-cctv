<?php

namespace App\Support;

class PublicCameraCatalog
{
    public static function all(): array
    {
        if (! config('public-camera.enabled')) {
            return [];
        }

        $primary = config('public-camera');
        unset($primary['additional'], $primary['enabled']);

        return array_merge([$primary], array_map(
            fn (array $camera): array => array_merge($primary, $camera),
            config('public-camera.additional', [])
        ));
    }

    public static function find(string $id): ?array
    {
        foreach (self::all() as $camera) {
            if ($camera['id'] === $id) {
                return $camera;
            }
        }

        return null;
    }
}
