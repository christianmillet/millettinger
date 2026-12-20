<?php

namespace App\Services\PhotoFilter;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sightengine's nudity model (nudity-2.1). A photo is held when the chance of
 * explicit content (sexual activity, sexual display or erotica) reaches the
 * threshold; swimsuits and bath-time photos score as "suggestive" and pass.
 * Clips under a minute go to the sync video endpoint and are held when any
 * frame crosses the line. If the service can't be reached, the upload is held
 * rather than let through.
 *
 * https://sightengine.com/docs/advanced-nudity-detection-model-2.1
 */
class Sightengine implements PhotoFilter
{
    private const EXPLICIT = ['sexual_activity', 'sexual_display', 'erotica'];

    public function __construct(
        private readonly string $user,
        private readonly string $secret,
        private readonly float $threshold = 0.5,
    ) {}

    public function check(string $path, string $mime): Verdict
    {
        $video = str_starts_with($mime, 'video/');
        $url = $video
            ? 'https://api.sightengine.com/1.0/video/check-sync.json'
            : 'https://api.sightengine.com/1.0/check.json';

        try {
            $response = Http::timeout($video ? 60 : 20)
                ->attach('media', fopen($path, 'r'), basename($path))
                ->post($url, [
                    'models' => 'nudity-2.1',
                    'api_user' => $this->user,
                    'api_secret' => $this->secret,
                ]);
        } catch (Throwable $e) {
            Log::warning('Image filter unreachable', ['error' => $e->getMessage()]);

            return Verdict::hold('The image filter could not be reached, so a host will check this one.');
        }

        if (! $response->successful() || $response->json('status') !== 'success') {
            Log::warning('Image filter error', ['status' => $response->status(), 'body' => $response->json('error')]);

            return Verdict::hold('The image filter could not check this one, so a host will.');
        }

        $results = $video
            ? collect($response->json('data.frames', []))->pluck('nudity')->filter()
            : collect([$response->json('nudity', [])]);

        $score = $results->map(fn (array $n) => max(array_map(fn ($k) => (float) ($n[$k] ?? 0), self::EXPLICIT)))->max() ?? 0.0;

        return $score >= $this->threshold
            ? Verdict::hold(sprintf('The image filter flagged this as possibly explicit (%d%%).', round($score * 100)))
            : Verdict::clear();
    }

    public function automatic(): bool
    {
        return true;
    }
}
