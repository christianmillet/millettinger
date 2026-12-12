<?php

namespace App\Support;

use App\Models\Relationship;

/**
 * Family links, ported from TrojanConnect's App\Support\Family. Every link is
 * stored in both directions so "who are X's relatives" is one lookup.
 */
class Family
{
    /** Allowed relations (the relative's role to the subject). */
    public const RELATIONS = [
        'spouse', 'parent', 'child', 'sibling',
        'grandparent', 'grandchild', 'cousin', 'aunt_uncle', 'niece_nephew',
    ];

    private const INVERSE = [
        'spouse' => 'spouse',
        'sibling' => 'sibling',
        'cousin' => 'cousin',
        'parent' => 'child',
        'child' => 'parent',
        'grandparent' => 'grandchild',
        'grandchild' => 'grandparent',
        'aunt_uncle' => 'niece_nephew',
        'niece_nephew' => 'aunt_uncle',
    ];

    /** One relative's role in words: "child", "aunt or uncle". */
    public const SINGULAR = [
        'spouse' => 'spouse', 'parent' => 'parent', 'child' => 'child', 'sibling' => 'sibling',
        'grandparent' => 'grandparent', 'grandchild' => 'grandchild', 'cousin' => 'cousin',
        'aunt_uncle' => 'aunt or uncle', 'niece_nephew' => 'niece or nephew',
    ];

    /** The same link read from the other person's side: a parent's child, an aunt's niece. */
    public static function inverse(string $relation): string
    {
        return self::INVERSE[$relation] ?? $relation;
    }

    /**
     * Link two people, writing both directions. (personId, relativeId, 'parent')
     * means "relative is the person's parent". True when the link is new.
     */
    public static function link(int $personId, int $relativeId, string $relation, ?int $createdBy = null, bool $confirmed = true): bool
    {
        if ($personId === $relativeId || ! in_array($relation, self::RELATIONS, true)) {
            return false;
        }

        $stamp = $confirmed ? now() : null;

        $link = Relationship::firstOrCreate(
            ['person_id' => $personId, 'relative_id' => $relativeId, 'relation' => $relation],
            ['created_by' => $createdBy, 'confirmed_at' => $stamp],
        );
        Relationship::firstOrCreate(
            ['person_id' => $relativeId, 'relative_id' => $personId, 'relation' => self::INVERSE[$relation]],
            ['created_by' => $createdBy, 'confirmed_at' => $stamp],
        );

        return $link->wasRecentlyCreated;
    }

    public static function unlink(int $personId, int $relativeId, string $relation): void
    {
        if (! in_array($relation, self::RELATIONS, true)) {
            return;
        }

        Relationship::where(['person_id' => $personId, 'relative_id' => $relativeId, 'relation' => $relation])->delete();
        Relationship::where(['person_id' => $relativeId, 'relative_id' => $personId, 'relation' => self::INVERSE[$relation]])->delete();
    }
}
