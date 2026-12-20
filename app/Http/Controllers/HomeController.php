<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Relationship;
use App\Models\Tribe;
use App\Support\Birthdays;
use App\Support\Circles;
use App\Support\Family;
use App\Support\Timeline;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The front door: the experience first, after TrojanConnect's community home
 * and Social page. What's happening right now, what's next, the newest photos
 * and clips, the people and family connections around you, birthdays and the
 * tribes, each a way to drill down into its own page.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $me = $user->person;
        $circle = $me ? Circles::of($me)->everyone() : collect();
        $withMine = ['rsvps' => fn ($q) => $q->where('person_id', $user->person_id ?? 0)];

        $soon = Event::query()->visibleTo($user)->with($withMine)->where('status', 'published')
            ->where('starts_at', '>=', now()->subDay())->orderBy('starts_at')->limit(20)->get();
        $live = $soon->filter(fn (Event $e) => $e->phase() === 'during')->values();
        $upcoming = $soon->filter(fn (Event $e) => $e->phase() === 'before')->take(6)->values();
        $featured = $upcoming->first();

        // This week in the family: the newest moments this viewer may see.
        $thisWeek = Timeline::for($user, fn ($q) => $q->where('created_at', '>=', now()->subDays(7)), false, 8);

        $photos = Photo::query()->visibleTo($user)->with('event')->latest()->limit(18)->get();

        // People: your circle first; a newcomer with no circle sees everyone.
        $peopleQuery = Person::query()->where('deceased', false)
            ->when($circle->count() > 1, fn ($q) => $q->whereIn('id', $circle->reject(fn ($id) => $id === $me?->id)));
        $people = (clone $peopleQuery)->orderByRaw('avatar_path is null')->inRandomOrder()->limit(18)->get();

        $connections = Relationship::query()->with(['person', 'relative'])
            ->whereColumn('person_id', '<', 'relative_id')->latest('id')->limit(8)->get();

        $myTribeIds = $me ? $me->tribes()->pluck('tribes.id') : collect();
        $tribes = Tribe::query()->get();
        $shownTribes = $tribes->filter(fn (Tribe $t) => $myTribeIds->contains($t->id))
            ->merge($tribes->whereNull('parent_id'))->unique('id')->take(8)->values();

        $memories = Comment::query()->with(['user', 'commentable'])->where('commentable_type', 'event')
            ->whereIn('commentable_id', Event::query()->visibleTo($user)->select('id'))
            ->latest()->limit(5)->get();

        return Inertia::render('Home', [
            'firstName' => $me?->nickname ?: $me?->first_name,
            'waiting' => $me ? $me->rsvps()->where('status', 'pending')
                ->whereHas('event', fn ($q) => $q->where('status', 'published')->where('starts_at', '>', now()))
                ->count() : 0,
            'live' => $live->map(fn (Event $e) => [...$e->card(), 'stream' => (bool) $e->stream_url]),
            'featured' => $featured ? [...$featured->card(), 'description' => str($featured->description)->limit(220)->toString(),
                'going' => $featured->rsvps()->where('status', 'yes')->count()] : null,
            'upcoming' => $upcoming->skip(1)->values()->map->card(),
            'thisWeek' => $thisWeek,
            'photos' => $photos->map(fn (Photo $p) => $p->card()),
            'people' => $people->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName(), 'avatar' => $p->avatarUrl()]),
            'peopleCount' => (clone $peopleQuery)->count(),
            'peopleAreCircle' => $circle->count() > 1,
            'connections' => $connections->map(fn (Relationship $r) => [
                'person' => ['id' => $r->person_id, 'name' => $r->person->displayName(), 'avatar' => $r->person->avatarUrl()],
                'relative' => ['id' => $r->relative_id, 'name' => $r->relative->displayName(), 'avatar' => $r->relative->avatarUrl()],
                'words' => Family::SINGULAR[$r->relation] ?? $r->relation,
            ]),
            'birthdays' => Birthdays::within($circle->count() > 1 ? $circle : Person::query()->pluck('id'), 30, $me?->id),
            'tribes' => $shownTribes->map(fn (Tribe $t) => [...$t->chip(), 'count' => $t->everyoneIds()->count(),
                'mine' => $myTribeIds->contains($t->id), 'parent' => $tribes->firstWhere('id', $t->parent_id)?->name]),
            'memories' => $memories->map(fn (Comment $c) => [...$c->card($user), 'event' => ['id' => $c->commentable_id, 'title' => $c->commentable?->title]]),
            'counts' => ['people' => Person::count(), 'households' => Household::count(), 'tribes' => $tribes->count()],
            'myPerson' => $me?->id,
        ]);
    }
}
