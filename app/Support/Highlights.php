<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Photo;
use Illuminate\Support\Collection;

/**
 * The few photos that stand for a moment, so nobody scrolls an endless wall.
 * They are the ones picked as highlights plus whatever people have hearted,
 * with room always kept for the guest of honor, the host and whoever brought
 * the photos. An album nobody has sorted yet shows an even spread of the day.
 */
class Highlights
{
    public const MAX = 10;

    /** The guest of honor gets this many sure places in a moment; the host and the uploaders get one each. */
    private const HONOR = 3;

    /**
     * @param  Collection<int, Photo>  $photos  One moment's, in the order taken, with people, uploader and hearts_count loaded.
     * @return list<int>
     */
    public static function pick(Collection $photos, Event $event, int $max = self::MAX): array
    {
        if ($photos->count() <= $max) {
            return $photos->pluck('id')->all();
        }

        $loved = $photos->where('hearts_count', '>', 0);
        $chosen = $photos->where('highlight', true);
        $picks = $chosen->merge($loved)->unique('id');
        if ($chosen->isEmpty()) {
            $rest = $photos->where('kind', 'photo')->whereNotIn('id', $picks->pluck('id'))->values();
            $picks = $picks->merge(self::spread($rest, max(0, $max - $picks->count())));
        }

        $sure = self::sure($picks, $event);

        return $picks
            ->sortByDesc(fn (Photo $p) => [$sure->has($p->id) ? 1 : 0, (int) $p->hearts_count, (int) $p->score])
            ->take($max)->pluck('id')->sortBy(fn (int $id) => $photos->search(fn (Photo $p) => $p->id === $id))->values()->all();
    }

    /**
     * Evenly spaced through the list.
     *
     * @param  Collection<int, Photo>  $photos
     * @return Collection<int, Photo>
     */
    public static function spread(Collection $photos, int $count): Collection
    {
        $photos = $photos->values();
        if ($photos->count() <= $count) {
            return $photos;
        }

        return collect($count ? range(0, $count - 1) : [])
            ->map(fn (int $i) => $photos[(int) floor(($i + .5) * $photos->count() / $count)]);
    }

    /**
     * @param  Collection<int, Photo>  $picks
     * @return Collection<int, int> Keyed by photo id.
     */
    private static function sure(Collection $picks, Event $event): Collection
    {
        $best = $picks->sortByDesc('score');
        $of = fn (?int $person, int $count) => $person
            ? $best->filter(fn (Photo $p) => $p->people->contains('id', $person))->take($count)->pluck('id') : collect();

        return $event->honorees->flatMap(fn ($p) => $of($p->id, self::HONOR))
            ->merge($of($event->host?->person_id, 1))
            ->merge($picks->pluck('uploader.person_id')->filter()->unique()->flatMap(fn (int $id) => $of($id, 1)))
            ->flip();
    }
}
