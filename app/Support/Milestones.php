<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\Tribe;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Your news is yours to announce. A milestone belongs to a person, a core
 * family (the household at one address), a tribe or an event, and only that
 * owner may post it:
 *
 *  - a person: that person
 *  - a household: any adult in it (this covers children and members with no login)
 *  - a tribe: a steward of the tribe
 *  - an event: the event's host
 */
class Milestones
{
    public const TYPES = ['person', 'household', 'tribe', 'event'];

    /**
     * What this user may post milestones for, for the form.
     *
     * @return Collection<int, array{type: string, id: int, label: string}>
     */
    public static function ownersFor(User $user): Collection
    {
        $me = $user->person;
        $owners = collect();

        if ($me) {
            $owners->push(['type' => 'person', 'id' => $me->id, 'label' => 'Me ('.$me->displayName().')']);
            if ($me->household && $me->isAdult()) {
                $owners->push(['type' => 'household', 'id' => $me->household_id, 'label' => $me->household->name.' (my household)']);
            }
            $stewardOf = DB::table('person_tribe')->where('person_id', $me->id)->where('is_steward', true)->pluck('tribe_id');
            Tribe::query()->whereIn('id', $stewardOf)->orderBy('name')->get()
                ->each(fn (Tribe $t) => $owners->push(['type' => 'tribe', 'id' => $t->id, 'label' => $t->name.' (tribe)']));
        }

        Event::query()->where('host_id', $user->id)->where('starts_at', '>=', now()->subYear())->orderByDesc('starts_at')->limit(20)->get()
            ->each(fn (Event $e) => $owners->push(['type' => 'event', 'id' => $e->id, 'label' => $e->title.' (event I host)']));

        return $owners->values();
    }

    public static function allows(User $user, string $type, int $id): bool
    {
        $me = $user->person;

        return match ($type) {
            'person' => $me !== null && $me->id === $id,
            'household' => $me !== null && $me->household_id === $id && $me->isAdult(),
            'tribe' => $me !== null && DB::table('person_tribe')
                ->where(['tribe_id' => $id, 'person_id' => $me->id, 'is_steward' => true])->exists(),
            'event' => Event::query()->whereKey($id)->where('host_id', $user->id)->exists(),
            default => false,
        };
    }

    /** The model a milestone belongs to. */
    public static function find(string $type, int $id): Person|Household|Tribe|Event|null
    {
        return match ($type) {
            'person' => Person::find($id),
            'household' => Household::find($id),
            'tribe' => Tribe::find($id),
            'event' => Event::find($id),
            default => null,
        };
    }
}
