<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Relationship;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Close family the recorded links point to but nobody has recorded: Jeff is
 * Chris's brother and Bill is Chris's father, so Bill is probably Jeff's too.
 * Only ever an offer, since half-siblings and second marriages are real.
 * People are followed by their links, never by name, so two Bills can't mix.
 */
class FamilyHints
{
    /**
     * A relative's role to someone, then that relative's own relative's role,
     * gives [the role it suggests, whether it usually holds]. Links through a
     * marriage may be step-family, so those are offered but not ticked.
     */
    private const RULES = [
        'sibling' => ['parent' => ['parent', true], 'sibling' => ['sibling', true]],
        'parent' => ['child' => ['sibling', true], 'spouse' => ['parent', false]],
        'child' => ['sibling' => ['child', true]],
        'spouse' => ['child' => ['child', false]],
    ];

    private const MAX_PARENTS = 2;

    /**
     * What everything recorded about a person suggests is missing.
     *
     * @return list<array{id: int, name: string, avatar: ?string, born: ?int, relation: string, role: string, because: string, likely: bool}>
     */
    public static function for(Person $person): array
    {
        return self::follow($person, $person->relationships()->orderBy('id')->get(['relative_id', 'relation']));
    }

    /**
     * What one more link would suggest, before it is saved: "relative is the
     * person's {relation}". Null is someone not on the site yet.
     *
     * @return list<array{id: int, name: string, avatar: ?string, born: ?int, relation: string, role: string, because: string, likely: bool}>
     */
    public static function through(?Person $person, int $relativeId, string $relation): array
    {
        return self::follow($person, collect([new Relationship(['relative_id' => $relativeId, 'relation' => $relation])]));
    }

    /**
     * Record the offers someone accepted. Anything that wasn't offered is ignored.
     *
     * @param  list<array<string, mixed>>  $offers
     * @param  list<array{relative_id: int|string, relation: string}>  $accepted
     */
    public static function accept(Person $person, array $offers, array $accepted, ?int $createdBy): void
    {
        $chosen = collect($accepted)->map(fn (array $a) => $a['relative_id'].':'.$a['relation']);

        foreach ($offers as $offer) {
            if ($chosen->contains($offer['id'].':'.$offer['relation'])) {
                Family::link($person->id, $offer['id'], $offer['relation'], $createdBy);
            }
        }
    }

    /** "Not right": stop suggesting this link, from either person's side. */
    public static function dismiss(int $personId, int $relativeId, string $relation, ?int $by = null): void
    {
        $row = fn (int $a, int $b, string $r) => [
            'person_id' => $a, 'relative_id' => $b, 'relation' => $r,
            'dismissed_by' => $by, 'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('dismissed_family_hints')->insertOrIgnore([
            $row($personId, $relativeId, $relation),
            $row($relativeId, $personId, Family::inverse($relation)),
        ]);
    }

    /**
     * @param  Collection<int, Relationship>  $links
     * @return list<array<string, mixed>>
     */
    private static function follow(?Person $person, Collection $links): array
    {
        $links = $links->filter(fn (Relationship $l) => isset(self::RULES[$l->relation]));
        if ($links->isEmpty()) {
            return [];
        }

        $own = $person ? $person->relationships()->get(['relative_id', 'relation']) : collect();
        $known = $own->concat($links)->pluck('relative_id')->push($person->id ?? 0)->flip();
        $parents = $own->concat($links)->where('relation', 'parent')->pluck('relative_id')->unique()->count();
        $dismissed = $person
            ? DB::table('dismissed_family_hints')->where('person_id', $person->id)->get()
                ->mapWithKeys(fn ($d) => [$d->relative_id.':'.$d->relation => true])
            : collect();

        $theirs = Relationship::query()->with(['person', 'relative'])
            ->whereIn('person_id', $links->pluck('relative_id'))->orderBy('id')->get()->groupBy('person_id');

        $hints = [];
        foreach ($links as $link) {
            foreach ($theirs[$link->relative_id] ?? [] as $next) {
                [$relation, $likely] = self::RULES[$link->relation][$next->relation] ?? [null, false];
                $id = (int) $next->relative_id;

                if ($relation === null || $known->has($id) || $dismissed->has("$id:$relation")
                    || ($relation === 'parent' && $parents >= self::MAX_PARENTS)
                    || (isset($hints[$id]) && ($hints[$id]['likely'] || ! $likely))) {
                    continue;
                }

                $hints[$id] = [
                    'id' => $id,
                    'name' => $next->relative->displayName(),
                    'avatar' => $next->relative->avatarUrl(),
                    'born' => $next->relative->birth_date?->year,
                    'relation' => $relation,
                    'role' => Family::SINGULAR[$relation],
                    'because' => $next->person->displayName().'’s '.Family::SINGULAR[$next->relation],
                    'likely' => $likely,
                ];
            }
        }

        // More candidates than there is room for: offer them all, tick none.
        $likelyParents = collect($hints)->where('relation', 'parent')->where('likely', true)->count();
        if ($parents + $likelyParents > self::MAX_PARENTS) {
            $hints = array_map(fn (array $h) => $h['relation'] === 'parent' ? [...$h, 'likely' => false] : $h, $hints);
        }

        return array_values($hints);
    }
}
