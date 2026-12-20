<?php

namespace App\Services\PhotoFilter;

/**
 * The safe default until an image filter service is connected: every upload
 * waits for a host to look at it and release it.
 */
class HoldForReview implements PhotoFilter
{
    public function check(string $path, string $mime): Verdict
    {
        return Verdict::hold('No image filter is connected yet, so a host checks every upload.');
    }

    public function automatic(): bool
    {
        return false;
    }
}
