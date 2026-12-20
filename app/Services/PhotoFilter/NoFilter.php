<?php

namespace App\Services\PhotoFilter;

/** Lets everything through. For a local copy and tests only, never production. */
class NoFilter implements PhotoFilter
{
    public function check(string $path, string $mime): Verdict
    {
        return Verdict::clear();
    }

    public function automatic(): bool
    {
        return false;
    }
}
