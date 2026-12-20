<?php

namespace App\Services\PhotoFilter;

/** What the image filter made of one upload. */
final readonly class Verdict
{
    public function __construct(public bool $held, public ?string $note = null) {}

    public static function clear(): self
    {
        return new self(false);
    }

    public static function hold(string $note): self
    {
        return new self(true, $note);
    }
}
