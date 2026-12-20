<?php

namespace App\Enums;

/** Who sees a moment. A moment inside an event is seen by that event's guest list instead. */
enum Audience: string
{
    case People = 'people';
    case Tribes = 'tribes';
    case Everyone = 'everyone';
    case JustMe = 'me';
    case Event = 'event';

    public function label(): string
    {
        return match ($this) {
            self::People => 'The people in it and their households',
            self::Tribes => 'Tribes',
            self::Everyone => 'Everyone on the site',
            self::JustMe => 'Just me',
            self::Event => 'The event’s guests',
        };
    }

    /** @return list<string> What a poster can pick (an event's moments take the event's guest list). */
    public static function choices(): array
    {
        return [self::People->value, self::Tribes->value, self::Everyone->value, self::JustMe->value];
    }
}
