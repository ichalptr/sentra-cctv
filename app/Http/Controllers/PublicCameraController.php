<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PublicCameraController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        abort_unless(config('public-camera.enabled'), 404);

        $id = $request->query('camera', 'gunung-agung');
        abort_unless(is_string($id), 404);
        abort_unless($request->user()->canViewCamera('public:'.$id), 403);
        $playlist = config('public-camera.playlist_url');
        $suffix = '';
        if ($id !== 'gunung-agung') {
            $camera = collect(config('public-camera.additional', []))->firstWhere('id', $id);
            abort_unless($camera, 404);
            $playlist = 'https://atcs.denpasarkota.go.id/stream/'.$camera['stream'].'/stream.m3u8';
            $suffix = '.'.$id;
        }
        $sequenceKey = 'public-camera.sequence'.$suffix;
        $result = Cache::remember('public-camera.status'.$suffix, now()->addSeconds(5), function () use ($playlist, $sequenceKey): array {
            $checkedAt = now()->toIso8601String();
            try {
                $response = Http::connectTimeout(3)->timeout(6)
                    ->withOptions(['allow_redirects' => false])
                    ->get($playlist);
            } catch (ConnectionException) {
                return ['status' => 'unavailable', 'checkedAt' => $checkedAt];
            }

            $body = $response->body();
            if (! $response->successful() || ! str_starts_with(trim($body), '#EXTM3U')
                || ! str_contains($body, '#EXTINF:') || str_contains($body, '#EXT-X-ENDLIST')
                || ! preg_match('/#EXT-X-MEDIA-SEQUENCE:(\d+)/', $body, $matches)) {
                return ['status' => 'unavailable', 'checkedAt' => $checkedAt];
            }

            $sequence = $matches[1];
            $previous = Cache::get($sequenceKey);
            $changedAt = $previous && $previous['sequence'] === $sequence
                ? $previous['changedAt'] : now()->timestamp;
            Cache::put($sequenceKey, ['sequence' => $sequence, 'changedAt' => $changedAt], now()->addMinutes(5));

            return [
                'status' => now()->timestamp - $changedAt > 30 ? 'stale' : 'available',
                'checkedAt' => $checkedAt,
            ];
        });

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
