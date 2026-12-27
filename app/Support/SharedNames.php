<?php

namespace App\Support;

use App\Models\Person;

/**
 * Which names more than one person goes by, living or remembered. Read once
 * per request and forgotten whenever a person changes ({@see Person::booted()}).
 */
class SharedNames
{
    /** @var array<string, int>|null */
    private ?array $counts = null;

    public function has(Person $person): bool
    {
        $this->counts ??= Person::query()->toBase()->get(['first_name', 'nickname', 'last_name'])
            ->countBy(fn ($p) => self::key(Person::shownName($p->first_name, $p->nickname, $p->last_name)))
            ->all();

        return ($this->counts[self::key($person->displayName())] ?? 0) > 1;
    }

    public function forget(): void
    {
        $this->counts = null;
    }

    private static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
