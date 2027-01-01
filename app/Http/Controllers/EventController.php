<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\RsvpStatus;
use App\Http\Requests\SaveEventRequest;
use App\Models\Chapter;
use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Rsvp;
use App\Models\Tribe;
use App\Support\GuestList;
use App\Support\Highlights;
use App\Support\PictureCheck;
use App\Support\StreamEmbed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventController extends Controller
{
    /** How many highlights the event page shows for each moment. */
    private const REEL = 6;

    /**
     * The shared calendar: a month grid of the events this person is invited
     * to or hosts, with the coming-up list beside it.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $month = rescue(fn () => Carbon::createFromFormat('Y-m', (string) $request->query('month'))->startOfMonth(), now()->startOfMonth(), false);
        $gridStart = $month->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $mine = fn () => Event::query()->visibleTo($user)
            ->with(['rsvps' => fn ($q) => $q->where('person_id', $user->person_id ?? 0)]);

        // The next gathering is the big one at the top; the rest follow as cards.
        $upcoming = $mine()->where('starts_at', '>=', now()->startOfDay())->where('status', 'published')
            ->orderBy('starts_at')->limit(13)->get();
        $featured = $upcoming->first();

        return Inertia::render('Events/Index', [
            'month' => $month->format('Y-m'),
            'monthLabel' => $month->format('F Y'),
            'prev' => $month->copy()->subMonth()->format('Y-m'),
            'next' => $month->copy()->addMonth()->format('Y-m'),
            'gridStart' => $gridStart->toDateString(),
            'gridEnd' => $gridEnd->toDateString(),
            'inMonth' => $mine()->whereBetween('starts_at', [$gridStart, $gridEnd->copy()->endOfDay()])
                ->orderBy('starts_at')->get()->map(fn (Event $e) => $this->card($e)),
            'featured' => $featured ? [
                ...$this->card($featured),
                'description' => str($featured->description)->limit(280)->toString(),
                'host' => $featured->host?->label(),
                'going' => $featured->rsvps()->where('status', 'yes')->count(),
            ] : null,
            'upcoming' => $upcoming->skip(1)->values()->map(fn (Event $e) => $this->card($e)),
            'canCreate' => $user->can('create', Event::class),
        ]);
    }

    /**
     * The event page: the one place for everything about an event. Before,
     * it is the invitation; during, the live page (feed, stream, comments);
     * after, the memory (album, comments, who was there).
     */
    public function show(Request $request, Event $event): Response
    {
        $this->authorize('view', $event);
        $user = $request->user();
        $me = $user->person;
        $event->load('host.person');

        // The people this viewer answers for: everyone invited from their household, them first.
        $mine = $me ? $event->rsvps()->with('person')
            ->whereHas('person', fn ($q) => $me->household_id
                ? $q->where('household_id', $me->household_id)->orWhere('people.id', $me->id)
                : $q->where('people.id', $me->id))
            ->get()
            ->sortBy(fn (Rsvp $r) => $r->person_id === $me->id ? 0 : 1)
            ->values() : collect();

        $canManage = $user->can('update', $event);
        $rsvps = $event->rsvps()->with(['person', 'responder'])->get();
        $face = fn (Rsvp $r) => ['id' => $r->person_id, 'name' => $r->person->label(), 'avatar' => $r->person->avatarUrl()];

        return Inertia::render('Events/Show', [
            'event' => [
                ...$this->card($event),
                'description' => $event->description,
                'address' => $event->address,
                'is_virtual' => $event->is_virtual,
                'stream_url' => $event->stream_url,
                'stream_embed' => StreamEmbed::for($event->stream_url),
                'host' => ['name' => $event->host->label(), 'person_id' => $event->host->person_id],
                'honorees' => $event->honorees->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label()]),
                'rsvp_deadline' => $event->rsvp_deadline?->toIso8601String(),
                'phase' => $event->phase(),
            ],
            'household' => $mine->map(fn (Rsvp $r) => [
                'person_id' => $r->person_id,
                'name' => $r->person->label(),
                'status' => $r->status->value,
            ]),
            'counts' => GuestList::counts($event),
            'going' => $rsvps->where('status', RsvpStatus::Yes)->sortBy(fn ($r) => $r->person->label())->values()->map($face),
            'maybe' => $rsvps->where('status', RsvpStatus::Maybe)->sortBy(fn ($r) => $r->person->label())->values()->map($face),
            ...$this->album($event),
            'comments' => $event->comments()->with('user.person')->get()->map(fn ($c) => $c->card($user)),
            'tagPeople' => $rsvps->map(fn (Rsvp $r) => ['id' => $r->person_id, 'name' => $r->person->label()])->sortBy('name')->values(),
            'canRsvp' => $user->can('rsvp', $event),
            'canManage' => $canManage,
            'invitations' => $canManage ? [
                'sent' => $rsvps->whereNotNull('invited_at')->count(),
                'unsent' => $rsvps->whereNull('invited_at')->count(),
            ] : null,
            'guests' => $canManage ? $rsvps
                ->sortBy(fn (Rsvp $r) => [$r->status === RsvpStatus::Pending ? 1 : 0, $r->person->last_name, $r->person->first_name])
                ->values()
                ->map(fn (Rsvp $r) => [
                    'id' => $r->person_id,
                    'name' => $r->person->label(),
                    'status' => $r->status->value,
                    'note' => $r->note,
                    'invited' => $r->invited_at !== null,
                    'has_email' => filled($r->person->email),
                    'answered_by' => $r->responder && $r->responder->id !== $r->person_id ? $r->responder->label() : null,
                ]) : [],
        ]);
    }

    /**
     * The album as the event page tells it: each moment's highlights and the
     * way to the rest, never the whole pile. While the event is on, the
     * newest photos come first instead.
     *
     * @return array<string, mixed>
     */
    private function album(Event $event): array
    {
        $photos = $event->photos()->with('people:id', 'uploader:id,person_id')->withCount('hearts')->get();
        $stills = $photos->where('kind', 'photo')->sortBy(fn (Photo $p) => AlbumController::takenOrder($p))->values();
        $chapters = $event->chapters()->get();
        $reel = function (?Chapter $chapter, Collection $mine) use ($event): array {
            $picks = Highlights::pick($mine, $event, self::REEL);

            return [
                'id' => $chapter?->id,
                'title' => $chapter?->title,
                'story' => $chapter?->story,
                'count' => $mine->count(),
                'photos' => $mine->whereIn('id', $picks)->values()->map(fn (Photo $p) => $p->card()),
            ];
        };

        return [
            'album' => ['photos' => $stills->count(), 'clips' => $photos->where('kind', 'video')->count()],
            'moments' => $chapters->map(fn (Chapter $c) => $reel($c, $stills->where('chapter_id', $c->id)->values()))
                ->push($reel(null, $stills->whereNull('chapter_id')->values()))
                ->filter(fn (array $m) => $m['count'] > 0)->values(),
            'latest' => $event->phase() === 'during'
                ? $photos->where('kind', 'photo')->take(12)->values()->map(fn (Photo $p) => $p->card()) : [],
            'clips' => $photos->where('kind', 'video')->values()->map(fn (Photo $p) => $p->card()),
        ];
    }

    public function create(): Response
    {
        $this->authorize('create', Event::class);

        return Inertia::render('Events/Form', [
            'event' => null,
            'selection' => ['people' => [], 'households' => [], 'tribes' => []],
            ...$this->choices(),
        ]);
    }

    public function store(SaveEventRequest $request): RedirectResponse
    {
        PictureCheck::ensure($request->file('cover'), 'cover');
        $event = Event::create([...$this->attributes($request), 'host_id' => $request->user()->id]);
        $this->saveCover($request, $event);
        GuestList::set($event, $request->validated('guests') ?? []);
        $event->honorees()->sync($request->validated('honorees') ?? []);

        return redirect()->route('events.show', $event)->with('status', 'Event created.');
    }

    public function edit(Event $event): Response
    {
        $this->authorize('update', $event);

        return Inertia::render('Events/Form', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'description' => $event->description,
                'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
                'ends_at' => $event->ends_at?->format('Y-m-d\TH:i'),
                'all_day' => $event->all_day,
                'location' => $event->location,
                'address' => $event->address,
                'rsvp_deadline' => $event->rsvp_deadline?->format('Y-m-d\TH:i'),
                'status' => $event->status->value,
                'stream_url' => $event->stream_url,
                'is_virtual' => $event->is_virtual,
                'cover_url' => $event->cover_path ? route('events.cover', $event) : null,
                'honorees' => $event->honorees()->pluck('people.id'),
            ],
            'selection' => GuestList::selection($event),
            ...$this->choices(),
        ]);
    }

    public function update(SaveEventRequest $request, Event $event): RedirectResponse
    {
        PictureCheck::ensure($request->file('cover'), 'cover');
        $event->update($this->attributes($request));
        $this->saveCover($request, $event);
        GuestList::set($event, $request->validated('guests') ?? []);
        $event->honorees()->sync($request->validated('honorees') ?? []);

        return redirect()->route('events.show', $event)->with('status', 'Event saved.');
    }

    /** The cover graphic, served through the app so only guests can see it. */
    public function cover(Event $event): StreamedResponse
    {
        $this->authorize('view', $event);
        abort_unless($event->cover_path && Storage::disk('local')->exists($event->cover_path), 404);

        return Storage::disk('local')->response($event->cover_path);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(SaveEventRequest $request): array
    {
        return collect($request->validated())->except(['cover', 'guests', 'honorees'])->all();
    }

    private function saveCover(SaveEventRequest $request, Event $event): void
    {
        if (! $request->hasFile('cover')) {
            return;
        }

        $old = $event->cover_path;
        $event->update(['cover_path' => $request->file('cover')->store('covers', 'local')]);

        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function choices(): array
    {
        return [
            'statuses' => array_map(fn (EventStatus $s) => $s->value, EventStatus::cases()),
            'people' => Person::query()->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label(), 'household_id' => $p->household_id]),
            'households' => Household::query()->withCount('members')->orderBy('name')->get()
                ->map(fn (Household $h) => ['id' => $h->id, 'name' => $h->name, 'size' => $h->members_count]),
            'tribes' => $this->tribeOptions(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Event $event): array
    {
        return $event->card();
    }

    /** @return list<array{id: int, name: string, size: int, depth: int}> Tribes in tree order, each under its parent. */
    private function tribeOptions(): array
    {
        $all = Tribe::query()->orderBy('name')->get();
        $out = [];
        $walk = function ($parentId, int $depth) use (&$walk, &$out, $all) {
            foreach ($all->where('parent_id', $parentId) as $t) {
                $out[] = ['id' => $t->id, 'name' => $t->name, 'size' => $t->everyoneIds()->count(), 'depth' => $depth];
                $walk($t->id, $depth + 1);
            }
        };
        $walk(null, 0);

        return $out;
    }
}
