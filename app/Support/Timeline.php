<?php

namespace App\Support;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Moment;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One stream, newest first, of the moments and the past events a viewer may
 * see. Events are not copied into moments: a timeline is a union of the two,
 * so the event page stays the single home for an event.
 */
class Timeline
{
    /**
     * @param  (Closure(Builder<Moment>): mixed)|null  $moments  Narrows the moments.
     * @param  (Closure(Builder<Event>): mixed)|false|null  $events  Narrows the past events; false leaves them out.
     * @return Collection<int, array<string, mixed>>
     */
    public static function for(User $viewer, ?Closure $moments = null, Closure|false|null $events = null, int $limit = 60, ?string $before = null): Collection
    {
        $momentRows = Moment::query()->visibleTo($viewer)
            ->with(['people', 'pets', 'place', 'event', 'photos'])
            ->when($moments, $moments)
            ->when($before, fn ($q) => $q->where('happened_on', '<', $before))
            ->orderByDesc('happened_on')->orderByDesc('id')
            ->limit($limit)->get()
            ->map(fn (Moment $m) => $m->card());

        $eventRows = $events === false ? collect() : Event::query()->visibleTo($viewer)
            ->where('status', EventStatus::Published->value)
            ->where('starts_at', '<', now())
            ->when($events, $events)
            ->when($before, fn ($q) => $q->where('starts_at', '<', $before))
            ->withCount('photos')
            ->with(['photos' => fn ($q) => $q->where('kind', 'photo')->limit(4)])
            ->orderByDesc('starts_at')->limit($limit)->get()
            ->map(fn (Event $e) => [
                'type' => 'event',
                'id' => $e->id,
                'title' => $e->title,
                'date' => $e->starts_at->toDateString(),
                'when' => $e->starts_at->format('F j, Y'),
                'place' => $e->location,
                'cover' => $e->cover_path ? route('events.cover', $e) : null,
                'covers' => $e->photos->map(fn ($p) => route('photos.file', [$p, 'thumb']))->values(),
                'count' => $e->photos_count,
            ]);

        return $momentRows->concat($eventRows)
            ->sortByDesc(fn (array $row) => $row['date'].'-'.($row['type'] === 'moment' ? '1' : '0').str_pad((string) $row['id'], 10, '0', STR_PAD_LEFT))
            ->take($limit)->values();
    }
}
