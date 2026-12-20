<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Pet;
use App\Models\Tribe;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who a signed-in viewer "is" for a moment's audience: their own household
 * (themselves included, so a parent sees a child's moments), that
 * household's pets, and their tribes with every tribe above them (being in
 * Ettinger Florida counts as being in the Ettinger tribe).
 */
final class Reach
{
    /**
     * @param  Collection<int, int>  $people
     * @param  Collection<int, int>  $pets
     * @param  Collection<int, int>  $tribes
     */
    private function __construct(
        public readonly Collection $people,
        public readonly Collection $pets,
        public readonly Collection $tribes,
    ) {}

    public static function of(User $user): self
    {
        $me = $user->person;
        if (! $me) {
            return new self(collect(), collect(), collect());
        }

        $people = $me->household_id
            ? Person::query()->where('household_id', $me->household_id)->pluck('id')
            : collect([$me->id]);
        $pets = $me->household_id ? Pet::query()->where('household_id', $me->household_id)->pluck('id') : collect();

        $tribes = DB::table('person_tribe')->where('person_id', $me->id)->pluck('tribe_id');
        $frontier = $tribes->all();
        while ($frontier) {
            $frontier = Tribe::query()->whereIn('id', $frontier)->whereNotNull('parent_id')
                ->whereNotIn('parent_id', $tribes)->pluck('parent_id')->all();
            $tribes = $tribes->merge($frontier)->unique();
        }

        $ints = fn (Collection $c) => $c->map(fn ($id) => (int) $id)->unique()->values();

        return new self($ints($people), $ints($pets), $ints($tribes));
    }
}
