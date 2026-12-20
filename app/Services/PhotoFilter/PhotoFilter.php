<?php

namespace App\Services\PhotoFilter;

/**
 * Checks every photo and clip before anyone else can see it, so nothing
 * NSFW reaches the site for any audience. Pick the service with
 * PHOTO_FILTER in .env (see config/services.php).
 */
interface PhotoFilter
{
    /** @param  string  $path  Absolute path to the stored file. */
    public function check(string $path, string $mime): Verdict;

    /** False when nothing is checked automatically (holding everything, or no filter at all). */
    public function automatic(): bool;
}
