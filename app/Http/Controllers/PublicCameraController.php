<?php

namespace App\Http\Controllers;

use App\Support\PublicCameraCatalog;
use DateTimeImmutable;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PublicCameraController extends Controller
{
    public function player(Request $request, string $camera): Response
    {
        $source = PublicCameraCatalog::find($camera);
        abort_unless($source, 404);
        abort_unless($request->user()->canViewCamera('public:'.$camera), 403);

        return response()->view('public-camera', ['camera' => $source]);
    }

    public function status(Request $request): JsonResponse
    {
        abort_unless(config('public-camera.enabled'), 404);
        $id = $request->query('camera', config('public-camera.id'));
        abort_unless(is_string($id), 404);
        abort_unless($request->user()->canViewCamera('public:'.$id), 403);
        $camera = PublicCameraCatalog::find($id);
        abort_unless($camera, 404);

        $playlist = $camera['playlist_url'];
        $key = hash('sha256', $id.'|'.$playlist);
        $sequenceKey = 'public-camera.sequence.'.$key;
        $result = Cache::remember('public-camera.status.'.$key, now()->addSeconds(5), function () use ($playlist, $sequenceKey, $camera): array {
            $checkedAt = now()->toIso8601String();
            $limit = (int) $camera['max_age_seconds'];
            $base = ['checkedAt' => $checkedAt, 'ageSeconds' => null, 'maxAgeSeconds' => $limit, 'withinTolerance' => null];
            try {
                $response = Http::connectTimeout(3)->timeout(6)
                    ->withOptions(['allow_redirects' => false])
                    ->get($playlist);
            } catch (ConnectionException) {
                return ['status' => 'unavailable', ...$base];
            }

            $body = $response->body();
            if (! $response->successful() || ! str_starts_with(trim($body), '#EXTM3U')
                || ! str_contains($body, '#EXTINF:') || str_contains($body, '#EXT-X-ENDLIST')
                || ! preg_match('/#EXT-X-MEDIA-SEQUENCE:(\d+)/', $body, $matches)) {
                return ['status' => 'unavailable', ...$base];
            }

            $sequence = $matches[1];
            $previous = Cache::get($sequenceKey);
            $changedAt = $previous && $previous['sequence'] === $sequence
                ? $previous['changedAt'] : now()->timestamp;
            Cache::put($sequenceKey, ['sequence' => $sequence, 'changedAt' => $changedAt], now()->addMinutes(5));

            $age = null;
            if (preg_match_all('/#EXT-X-PROGRAM-DATE-TIME:([^\r\n]+)/', $body, $timestamps)) {
                try {
                    $timestamp = new DateTimeImmutable(end($timestamps[1]));
                    $seconds = now()->timestamp - $timestamp->getTimestamp();
                    if ($seconds >= -15) {
                        $age = max(0, $seconds);
                    }
                } catch (Exception) {
                    $age = null;
                }
            }

            return [
                ...$base,
                'status' => now()->timestamp - $changedAt > 30 || ($age !== null && $age >= $limit) ? 'stale' : 'available',
                'ageSeconds' => $age,
                'withinTolerance' => $age === null ? null : $age < $limit,
            ];
        });

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
