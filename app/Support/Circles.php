<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Relationship;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The people one person already knows, read straight from the records, after
 * TrojanConnect's Circles: nobody sends a friend request. Household, family
 * links and shared tribes already say who matters to whom, and "relevant"
 * means whatever happens inside these circles. Query-only.
 */
final class Circles
{
    private function __construct(private readonly Person $person) {}

    public static function of(Person $person): self
    {
        return new self($person);
    }

    /** @return Collection<int, int> */
    public function household(): Collection
    {
        if ($this->person->household_id === null) {
            return collect();
        }

        return self::ints(Person::query()->where('household_id', $this->person->household_id)
            ->whereKeyNot($this->person->id)->pluck('id'));
    }

    /** @return Collection<int, int> Everyone linked as family (links are stored both ways). */
    public function family(): Collection
    {
        return self::ints(Relationship::query()->where('person_id', $this->person->id)->distinct()->pluck('relative_id'));
    }

    /**
     * @return Collection<int, int> Everyone in this person's tribes, reaching up
     *                              one level so the wider branch counts too.
     */
    public function tribes(): Collection
    {
        $ids = collect();
        foreach ($this->person->tribes()->with('parent')->get() as $tribe) {
            $ids = $ids->merge(($tribe->parent ?? $tribe)->everyoneIds());
        }

        return self::ints($ids->reject(fn ($id) => (int) $id === $this->person->id)->unique());
    }

    /** @return Collection<int, int> All of the above, this person included. */
    public function everyone(): Collection
    {
        return $this->household()->merge($this->family())->merge($this->tribes())
            ->push($this->person->id)->unique()->values();
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, int>
     */
    private static function ints(Collection $ids): Collection
    {
        return $ids->map(fn ($id) => (int) $id)->values();
    }
}
