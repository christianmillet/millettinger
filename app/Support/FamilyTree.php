<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Relationship;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * A person's family as the tree chart draws it (resources/js/Components/Tree):
 * the people within three generations either way, the couples, the parent lines
 * and the sibling pairs. The graph shape is TrojanConnect's; the walk is
 * simpler, since there are no yearbook guesses to fold in.
 */
class FamilyTree
{
    /** Stops a runaway walk through a heavily linked family. */
    private const MAX_PEOPLE = 80;

    private const GENERATIONS = 3;

    /** How far up (-) or down (+) a relation moves from the person it is read from. */
    private const STEP = [
        'spouse' => 0, 'sibling' => 0, 'cousin' => 0,
        'parent' => -1, 'aunt_uncle' => -1, 'grandparent' => -2,
        'child' => 1, 'niece_nephew' => 1, 'grandchild' => 2,
    ];

    /**
     * What a chain of relations from the root makes someone, for the common
     * chains. Anything longer is just "Relative".
     */
    private const CHAINS = [
        'spouse' => 'Spouse', 'parent' => 'Parent', 'child' => 'Child', 'sibling' => 'Sibling',
        'grandparent' => 'Grandparent', 'grandchild' => 'Grandchild', 'cousin' => 'Cousin',
        'aunt_uncle' => 'Aunt/Uncle', 'niece_nephew' => 'Niece/Nephew',
        'parent.parent' => 'Grandparent', 'child.child' => 'Grandchild',
        'parent.sibling' => 'Aunt/Uncle', 'parent.spouse' => 'Parent',
        'sibling.child' => 'Niece/Nephew', 'sibling.spouse' => 'Sibling-in-law',
        'spouse.sibling' => 'Sibling-in-law', 'spouse.parent' => 'Parent-in-law',
        'spouse.child' => 'Child', 'child.spouse' => 'Child-in-law',
        'parent.child' => 'Sibling', 'parent.sibling.child' => 'Cousin', 'aunt_uncle.child' => 'Cousin',
        'parent.parent.parent' => 'Great-grandparent', 'child.child.child' => 'Great-grandchild',
        'grandparent.parent' => 'Great-grandparent', 'grandchild.child' => 'Great-grandchild',
        'parent.grandparent' => 'Great-grandparent', 'child.grandchild' => 'Great-grandchild',
        'parent.parent.sibling' => 'Great-aunt/uncle', 'grandparent.sibling' => 'Great-aunt/uncle',
        'sibling.child.child' => 'Grandniece/nephew', 'niece_nephew.child' => 'Grandniece/nephew',
        'parent.parent.child' => 'Aunt/Uncle', 'child.child.parent' => 'Child',
    ];

    /**
     * @return array{root: int, people: list<array<string, mixed>>, couples: list<array<string, mixed>>, parents: list<array<string, mixed>>, siblings: list<array<string, mixed>>, placeholders: list<array<string, mixed>>, total: int}
     */
    public static function build(Person $root, ?User $viewer = null): array
    {
        $kin = self::walk($root);
        $people = Person::query()->whereIn('id', array_keys($kin))->get()->keyBy('id');
        $edges = self::edges($people->keys()->all());
        $parented = collect($edges['parents'])->pluck('child')->flip();

        return [
            'root' => $root->id,
            'people' => self::people($root, $people, $kin, $viewer),
            'couples' => $edges['couples'],
            'parents' => $edges['parents'],
            'siblings' => array_values(array_filter(
                $edges['siblings'],
                fn (array $s) => ! $parented->has($s['a']) && ! $parented->has($s['b']),
            )),
            'placeholders' => [],
            'total' => count($kin) - 1,
        ];
    }

    /**
     * Breadth-first from the root: each person's generation and the chain of
     * relations that first reached them.
     *
     * @return array<int, array{generation: int, chain: list<string>}>
     */
    private static function walk(Person $root): array
    {
        $kin = [$root->id => ['generation' => 0, 'chain' => []]];
        $frontier = [$root->id];

        while ($frontier !== [] && count($kin) < self::MAX_PEOPLE) {
            $links = Relationship::query()->whereIn('person_id', $frontier)->orderBy('id')
                ->get(['person_id', 'relative_id', 'relation']);
            $next = [];

            foreach ($links as $link) {
                $from = $kin[$link->person_id];
                $generation = $from['generation'] + (self::STEP[$link->relation] ?? 0);

                if (isset($kin[$link->relative_id]) || abs($generation) > self::GENERATIONS || count($kin) >= self::MAX_PEOPLE) {
                    continue;
                }

                $kin[$link->relative_id] = ['generation' => $generation, 'chain' => [...$from['chain'], $link->relation]];
                $next[] = $link->relative_id;
            }

            $frontier = $next;
        }

        return $kin;
    }

    /**
     * @param  list<int>  $ids
     * @return array{couples: list<array<string, mixed>>, parents: list<array<string, mixed>>, siblings: list<array<string, mixed>>}
     */
    private static function edges(array $ids): array
    {
        $couples = $parents = $siblings = [];

        $rows = Relationship::query()->whereIn('person_id', $ids)->whereIn('relative_id', $ids)
            ->whereIn('relation', ['spouse', 'parent', 'child', 'sibling'])
            ->orderBy('id')->get(['person_id', 'relative_id', 'relation']);

        foreach ($rows as $row) {
            [$a, $b] = [(int) $row->person_id, (int) $row->relative_id];
            $pair = min($a, $b).':'.max($a, $b);
            $both = ['a' => min($a, $b), 'b' => max($a, $b), 'inferred' => false];

            match ($row->relation) {
                'spouse' => $couples[$pair] ??= $both,
                'sibling' => $siblings[$pair] ??= $both,
                'parent' => $parents[$pair] ??= ['parent' => $b, 'child' => $a, 'inferred' => false],
                'child' => $parents[$pair] ??= ['parent' => $a, 'child' => $b, 'inferred' => false],
            };
        }

        return ['couples' => array_values($couples), 'parents' => array_values($parents), 'siblings' => array_values($siblings)];
    }

    /**
     * @param  Collection<int, Person>  $people
     * @param  array<int, array{generation: int, chain: list<string>}>  $kin
     * @return list<array<string, mixed>>
     */
    private static function people(Person $root, Collection $people, array $kin, ?User $viewer): array
    {
        $direct = Relationship::query()->where('person_id', $root->id)->pluck('relative_id')->flip();

        return $people->values()
            ->sort(fn (Person $a, Person $b) => [$kin[$a->id]['generation'], $a->birth_date?->timestamp ?? PHP_INT_MAX, $a->id]
                <=> [$kin[$b->id]['generation'], $b->birth_date?->timestamp ?? PHP_INT_MAX, $b->id])
            ->map(fn (Person $p) => [
                'id' => $p->id,
                'name' => $p->label(),
                'first' => $p->shortName(),
                'grad_year' => null,
                'year_label' => $p->birth_date ? (string) $p->birth_date->year : null,
                'face' => null,
                'href' => route('people.show', $p->id, false),
                'tree_href' => route('people.tree', $p->id, false),
                'family_only' => false,
                'deceased' => (bool) $p->deceased,
                'is_root' => $p->id === $root->id,
                'relation' => $p->id === $root->id ? 'self' : (end($kin[$p->id]['chain']) ?: 'relative'),
                'relation_label' => self::label($root, $p, $kin[$p->id]['chain'], $viewer),
                'generation' => $kin[$p->id]['generation'],
                'inferred' => false,
                'evidence' => null,
                'confidence' => null,
                'direct' => $p->id !== $root->id && $direct->has($p->id),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $chain
     */
    private static function label(Person $root, Person $person, array $chain, ?User $viewer): string
    {
        if ($person->id === $root->id) {
            return $viewer?->person_id === $root->id ? 'You' : '';
        }

        return self::CHAINS[implode('.', $chain)] ?? 'Relative';
    }
}
