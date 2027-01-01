<?php

namespace App\Enums;

/** The image filter's verdict on an upload. Held photos are never shown until a host releases them. */
enum Screening: string
{
    case Clear = 'clear';
    case Held = 'held';
    case Released = 'released';

    /** Still being sorted by whoever uploaded it, and seen by no one else. */
    case Draft = 'draft';

    /** @return list<string> */
    public static function shown(): array
    {
        return [self::Clear->value, self::Released->value];
    }
}
