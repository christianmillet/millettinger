<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Support\Collection;

/**
 * Whose birthday is coming up, among a set of people: the next date, how many
 * days away, and the age they turn. Living people with a birth date only.
 */
final class Birthdays
{
    /**
     * @param  Collection<int, int>  $personIds
     * @return Collection<int, array{id: int, name: string, avatar: ?string, date: string, in_days: int, turns: int}>
     */
    public static function within(Collection $personIds, int $days, ?int $except = null): Collection
    {
        $today = now()->startOfDay();

        return Person::query()->whereIn('id', $personIds)
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->whereNotNull('birth_date')->where('deceased', false)->get()
            ->map(function (Person $p) use ($today) {
                $next = $p->birth_date->copy()->year($today->year);
                if ($next->lt($today)) {
                    $next->addYear();
                }

                return [
                    'id' => $p->id,
                    'name' => $p->displayName(),
                    'avatar' => $p->avatarUrl(),
                    'date' => $next->format('M j'),
                    'in_days' => (int) $today->diffInDays($next),
                    'turns' => $next->year - $p->birth_date->year,
                ];
            })
            ->filter(fn (array $b) => $b['in_days'] <= $days)
            ->sortBy('in_days')->values();
    }
}
