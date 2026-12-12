<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\RsvpStatus;
use App\Http\Requests\SaveEventRequest;
use App\Models\Event;
use App\Models\Group;
use App\Models\Household;
use App\Models\Person;
use App\Models\Rsvp;
use App\Support\GuestList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventController extends Controller
{
    /** The shared calendar: the events this person is invited to or hosts. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $events = Event::query()->visibleTo($user)
            ->with(['rsvps' => fn ($q) => $q->where('person_id', $user->person_id ?? 0)])
            ->orderBy('starts_at')
            ->get();

        $now = now();

        return Inertia::render('Events/Index', [
            'upcoming' => $events->filter(fn (Event $e) => ($e->ends_at ?? $e->starts_at)->gte($now))->values()->map(fn (Event $e) => $this->card($e)),
            'past' => $events->filter(fn (Event $e) => ($e->ends_at ?? $e->starts_at)->lt($now))->sortByDesc('starts_at')->take(12)->values()->map(fn (Event $e) => $this->card($e)),
            'canCreate' => $user->can('create', Event::class),
        ]);
    }

    public function show(Request $request, Event $event): Response
    {
        $this->authorize('view', $event);
        $user = $request->user();
        $me = $user->person;

        // The people this viewer answers for: everyone invited from their household, them first.
        $mine = $me ? $event->rsvps()->with('person')
            ->whereHas('person', fn ($q) => $me->household_id
                ? $q->where('household_id', $me->household_id)->orWhere('people.id', $me->id)
                : $q->where('people.id', $me->id))
            ->get()
            ->sortBy(fn (Rsvp $r) => $r->person_id === $me->id ? 0 : 1)
            ->values() : collect();

        $canManage = $user->can('update', $event);

        return Inertia::render('Events/Show', [
            'event' => [
                ...$this->card($event),
                'description' => $event->description,
                'address' => $event->address,
                'host' => $event->host->name,
                'rsvp_deadline' => $event->rsvp_deadline?->toIso8601String(),
            ],
            'household' => $mine->map(fn (Rsvp $r) => [
                'person_id' => $r->person_id,
                'name' => $r->person->displayName(),
                'status' => $r->status->value,
            ]),
            'counts' => GuestList::counts($event),
            'canRsvp' => $user->can('rsvp', $event),
            'canManage' => $canManage,
            'guests' => $canManage ? $event->rsvps()->with(['person', 'responder'])->get()
                ->sortBy(fn (Rsvp $r) => [$r->status === RsvpStatus::Pending ? 1 : 0, $r->person->last_name, $r->person->first_name])
                ->values()
                ->map(fn (Rsvp $r) => [
                    'name' => $r->person->displayName(),
                    'status' => $r->status->value,
                    'answered_by' => $r->responder && $r->responder->id !== $r->person_id ? $r->responder->displayName() : null,
                ]) : [],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Event::class);

        return Inertia::render('Events/Form', [
            'event' => null,
            'selection' => ['people' => [], 'households' => [], 'groups' => []],
            ...$this->choices(),
        ]);
    }

    public function store(SaveEventRequest $request): RedirectResponse
    {
        $event = Event::create([...$this->attributes($request), 'host_id' => $request->user()->id]);
        $this->saveCover($request, $event);
        GuestList::set($event, $request->validated('guests') ?? []);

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
                'cover_url' => $event->cover_path ? route('events.cover', $event) : null,
            ],
            'selection' => GuestList::selection($event),
            ...$this->choices(),
        ]);
    }

    public function update(SaveEventRequest $request, Event $event): RedirectResponse
    {
        $event->update($this->attributes($request));
        $this->saveCover($request, $event);
        GuestList::set($event, $request->validated('guests') ?? []);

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
        return collect($request->validated())->except(['cover', 'guests'])->all();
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
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName(), 'household_id' => $p->household_id]),
            'households' => Household::query()->withCount('members')->orderBy('name')->get()
                ->map(fn (Household $h) => ['id' => $h->id, 'name' => $h->name, 'size' => $h->members_count]),
            'groups' => Group::query()->withCount('members')->orderBy('name')->get()
                ->map(fn (Group $g) => ['id' => $g->id, 'name' => $g->name, 'size' => $g->members_count]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Event $event): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'all_day' => $event->all_day,
            'location' => $event->location,
            'status' => $event->status->value,
            'cover_url' => $event->cover_path ? route('events.cover', $event) : null,
            'my_status' => $event->relationLoaded('rsvps') ? $event->rsvps->first()?->status->value : null,
        ];
    }
}
