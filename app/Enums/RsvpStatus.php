<?php

namespace App\Enums;

enum RsvpStatus: string
{
    case Pending = 'pending';
    case Yes = 'yes';
    case No = 'no';
    case Maybe = 'maybe';

    /** @return list<string> The answers a guest can give. */
    public static function answers(): array
    {
        return [self::Yes->value, self::No->value, self::Maybe->value];
    }
}
