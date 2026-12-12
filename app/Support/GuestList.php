<?php

namespace App\Support;

use App\Enums\RsvpStatus;
use App\Models\Event;
use App\Models\Person;
use App\Models\Rsvp;
use App\Models\Tribe;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns the guest list a host built (people, households, tribes) into one
 * RSVP row per invited person. Answers already given are kept; people who
 * fell off the list lose their row, and with it access to the event.
 */
class GuestList
{
    /**
     * @return Collection<int, int> The ids of every person the guest list reaches.
     */
    public static function personIds(Event $event): Collection
    {
        $invitations = $event->invitations()->get(['invitee_type', 'invitee_id']);
        $ids = fn (string $type) => $invitations->where('invitee_type', $type)->pluck('invitee_id');

        return $ids('person')
            ->merge(Person::query()->whereIn('household_id', $ids('household'))->pluck('id'))
            ->merge(Tribe::query()->whereIn('id', $ids('tribe'))->get()->flatMap(fn (Tribe $t) => $t->everyoneIds()))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * Replace the guest list with these people, households and tribes, then sync RSVPs.
     *
     * @param  array{people?: list<int>, households?: list<int>, tribes?: list<int>}  $guests
     */
    public static function set(Event $event, array $guests): void
    {
        DB::transaction(function () use ($event, $guests) {
            $event->invitations()->delete();

            $rows = collect([
                'person' => $guests['people'] ?? [],
                'household' => $guests['households'] ?? [],
                'tribe' => $guests['tribes'] ?? [],
            ])->flatMap(fn (array $ids, string $type) => collect($ids)->unique()->map(fn ($id) => [
                'invitee_type' => $type, 'invitee_id' => (int) $id,
            ]));

            $event->invitations()->createMany($rows->all());

            self::sync($event);
        });
    }

    public static function sync(Event $event): void
    {
        $wanted = self::personIds($event);

        $event->rsvps()->whereNotIn('person_id', $wanted)->delete();

        $existing = $event->rsvps()->pluck('person_id');

        foreach ($wanted->diff($existing) as $personId) {
            Rsvp::create(['event_id' => $event->id, 'person_id' => $personId, 'status' => RsvpStatus::Pending]);
        }
    }

    /**
     * The guest list as the host built it, for the edit form.
     *
     * @return array{people: list<int>, households: list<int>, tribes: list<int>}
     */
    public static function selection(Event $event): array
    {
        $invitations = $event->invitations()->get(['invitee_type', 'invitee_id']);
        $ids = fn (string $type) => $invitations->where('invitee_type', $type)->pluck('invitee_id')->map(fn ($id) => (int) $id)->values()->all();

        return ['people' => $ids('person'), 'households' => $ids('household'), 'tribes' => $ids('tribe')];
    }

    /**
     * Head counts by answer.
     *
     * @return array<string, int>
     */
    public static function counts(Event $event): array
    {
        $counts = $event->rsvps()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(RsvpStatus::cases())
            ->mapWithKeys(fn (RsvpStatus $s) => [$s->value => (int) ($counts[$s->value] ?? 0)])
            ->all();
    }
}
