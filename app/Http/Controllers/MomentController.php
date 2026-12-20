<?php

namespace App\Http\Controllers;

use App\Enums\Audience;
use App\Enums\MomentKind;
use App\Enums\Screening;
use App\Models\Event;
use App\Models\Moment;
use App\Models\Person;
use App\Models\Pet;
use App\Models\Photo;
use App\Models\Place;
use App\Models\Tribe;
use App\Models\User;
use App\Services\PhotoStore;
use App\Support\Milestones;
use App\Support\Reach;
use App\Support\Timeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Memories: the family's scrapbook. Moments (the puppy, the play, the
 * engagement) and past events in one stream, newest first, the way a photos
 * app reads by year, month and day.
 */
class MomentController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $show = $request->string('show')->toString() ?: null;
        $before = $request->date('before')?->toDateString();

        $items = Timeline::for(
            $user,
            fn ($q) => $show === 'milestones'
                ? $q->whereIn('kind', collect(MomentKind::cases())->filter->isMilestone()->map->value->values()->all())
                : $q,
            $show === 'milestones' ? false : null,
            60,
            $before,
        );

        return Inertia::render('Memories/Index', [
            'items' => $items,
            'next' => $items->count() === 60 ? route('memories', array_filter(['show' => $show, 'before' => $items->last()['date']])) : null,
            'show' => $show,
            'held' => Photo::query()->where('uploaded_by', $user->id)->where('screening', Screening::Held->value)->count(),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $me = $user->person;
        $event = $request->integer('event') ? Event::find($request->integer('event')) : null;
        if ($event && $user->cannot('view', $event)) {
            $event = null;
        }

        return Inertia::render('Memories/Create', [
            ...$this->formOptions($user),
            'preset' => [
                'event_id' => $event?->id,
                'happened_on' => $event?->starts_at->toDateString() ?? now()->toDateString(),
                'place' => $event?->location,
                'about' => $request->integer('person') ? [$request->integer('person')] : [],
                'pets' => $request->integer('pet') ? [$request->integer('pet')] : [],
                'kind' => $request->string('kind')->toString() ?: 'everyday',
                'me' => $me?->id,
            ],
        ]);
    }

    public function store(Request $request, PhotoStore $store): RedirectResponse
    {
        $user = $request->user();
        $data = $this->validated($request);
        $kind = MomentKind::from($data['kind']);

        [$ownerType, $ownerId] = $this->owner($user, $kind, $data);
        $eventId = $ownerType === 'event' ? $ownerId : ($data['event_id'] ?? null);
        if ($eventId) {
            $this->authorize('view', Event::findOrFail($eventId));
        }

        $moment = DB::transaction(function () use ($user, $data, $kind, $ownerType, $ownerId, $eventId) {
            $moment = Moment::create([
                'title' => $data['title'],
                'story' => $data['story'] ?? null,
                'kind' => $kind,
                'happened_on' => $data['happened_on'],
                'date_precision' => $data['date_precision'] ?? 'day',
                'audience' => $eventId ? Audience::Event : Audience::from($data['audience']),
                'event_id' => $eventId,
                'place_id' => Place::named($data['place'] ?? null, $user)?->id,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'posted_by' => $user->id,
            ]);
            $about = collect($data['about'] ?? []);
            // A person's milestone is about them, whatever else is ticked.
            if ($ownerType === 'person') {
                $about->push($ownerId);
            }
            $this->syncPeople($moment, $about, collect($data['there'] ?? []));
            $moment->pets()->sync($data['pets'] ?? []);
            $moment->tribes()->sync($moment->audience === Audience::Tribes ? ($data['tribes'] ?? []) : []);

            return $moment;
        });

        $held = $this->addPhotos($request, $store, $moment);

        return redirect()->route('memories.show', $moment)->with('status', $this->postedLine('Moment posted.', $held));
    }

    public function show(Request $request, Moment $moment): Response
    {
        $this->authorize('view', $moment);
        $user = $request->user();
        $moment->load(['people', 'pets', 'place', 'event', 'photos.people', 'tribes', 'poster', 'comments.user', 'owner']);

        return Inertia::render('Memories/Show', [
            'moment' => [
                ...$moment->card(),
                'audience' => $moment->audienceLabel(),
                'posted_by' => $moment->poster?->name,
                'posted_at' => $moment->created_at->toIso8601String(),
                'owner' => $moment->owner ? $this->ownerLabel($moment) : null,
                'photos' => $moment->photos->map(fn (Photo $p) => $p->card())->values(),
                'can_edit' => $user->can('update', $moment),
                'can_add' => $user->can('addPhotos', $moment),
                'mine_held' => Photo::query()->where('moment_id', $moment->id)->where('uploaded_by', $user->id)
                    ->where('screening', Screening::Held->value)->count(),
            ],
            // Who this viewer may take out of it: themselves, or someone in their household.
            'canUntag' => Reach::of($user)->people->intersect($moment->people->pluck('id'))->values(),
            'comments' => $moment->comments->map(fn ($c) => $c->card($user))->values(),
        ]);
    }

    public function edit(Request $request, Moment $moment): Response
    {
        $this->authorize('update', $moment);
        $moment->load(['people', 'pets', 'place', 'tribes']);

        return Inertia::render('Memories/Create', [
            ...$this->formOptions($request->user()),
            'moment' => [
                'id' => $moment->id,
                'title' => $moment->title,
                'story' => $moment->story,
                'kind' => $moment->kind->value,
                'happened_on' => $moment->happened_on->toDateString(),
                'date_precision' => $moment->date_precision,
                'place' => $moment->place?->name,
                'audience' => $moment->audience->value,
                'event_id' => $moment->event_id,
                'tribes' => $moment->tribes->pluck('id'),
                'about' => $moment->people->where('pivot.role', 'about')->pluck('id')->values(),
                'there' => $moment->people->where('pivot.role', 'there')->pluck('id')->values(),
                'pets' => $moment->pets->pluck('id'),
                'owner_type' => $moment->owner_type,
                'owner_id' => $moment->owner_id,
            ],
        ]);
    }

    public function update(Request $request, Moment $moment): RedirectResponse
    {
        $this->authorize('update', $moment);
        $data = $this->validated($request, editing: true);
        $kind = MomentKind::from($data['kind']);
        [$ownerType, $ownerId] = $this->owner($request->user(), $kind, $data, $moment);
        $eventId = $ownerType === 'event' ? $ownerId : ($data['event_id'] ?? null);
        if ($eventId && $eventId !== $moment->event_id) {
            $this->authorize('view', Event::findOrFail($eventId));
        }

        DB::transaction(function () use ($moment, $data, $kind, $ownerType, $ownerId, $eventId, $request) {
            $moment->update([
                'title' => $data['title'],
                'story' => $data['story'] ?? null,
                'kind' => $kind,
                'happened_on' => $data['happened_on'],
                'date_precision' => $data['date_precision'] ?? 'day',
                'audience' => $eventId ? Audience::Event : Audience::from($data['audience']),
                'event_id' => $eventId,
                'place_id' => Place::named($data['place'] ?? null, $request->user())?->id,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
            ]);
            $about = collect($data['about'] ?? []);
            if ($ownerType === 'person') {
                $about->push($ownerId);
            }
            $this->syncPeople($moment, $about, collect($data['there'] ?? []));
            $moment->pets()->sync($data['pets'] ?? []);
            $moment->tribes()->sync($moment->audience === Audience::Tribes ? ($data['tribes'] ?? []) : []);
            Photo::query()->where('moment_id', $moment->id)->update(['event_id' => $eventId]);
        });

        return redirect()->route('memories.show', $moment)->with('status', 'Saved.');
    }

    public function destroy(Moment $moment, PhotoStore $store): RedirectResponse
    {
        $this->authorize('delete', $moment);
        // Photos the poster added go with it; other people's stay in the event album if there is one.
        Photo::query()->where('moment_id', $moment->id)->get()->each(function (Photo $p) use ($moment, $store) {
            $p->event_id && $p->uploaded_by !== $moment->posted_by ? $p->update(['moment_id' => null]) : $store->delete($p);
        });
        $moment->delete();

        return redirect()->route('memories')->with('status', 'Moment removed.');
    }

    /** "Add yours": more photos into the same moment, from anyone who was there. */
    public function photos(Request $request, Moment $moment, PhotoStore $store): RedirectResponse
    {
        $this->authorize('addPhotos', $moment);
        $request->validate($this->photoRules(required: true), $this->photoMessages());
        $held = $this->addPhotos($request, $store, $moment);

        return back()->with('status', $this->postedLine('Added.', $held));
    }

    /** Take yourself (or someone in your household) out of a moment. */
    public function untag(Request $request, Moment $moment, Person $person): RedirectResponse
    {
        $this->authorize('view', $moment);
        abort_unless(Reach::of($request->user())->people->contains($person->id) || $request->user()->can('update', $moment), 403);

        $moment->people()->detach($person->id);
        DB::table('person_photo')->where('person_id', $person->id)
            ->whereIn('photo_id', Photo::query()->where('moment_id', $moment->id)->select('id'))->delete();

        return back()->with('status', $person->displayName().' is no longer tagged in this moment.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $editing = false): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'story' => ['nullable', 'string', 'max:5000'],
            'kind' => ['required', Rule::enum(MomentKind::class)],
            'happened_on' => ['required', 'date', 'before:tomorrow', 'after:1800-01-01'],
            'date_precision' => ['nullable', Rule::in(Moment::PRECISIONS)],
            'place' => ['nullable', 'string', 'max:120'],
            'audience' => ['required_without:event_id', 'nullable', Rule::in(Audience::choices())],
            'tribes' => ['array', 'required_if:audience,tribes'],
            'tribes.*' => ['integer', 'exists:tribes,id'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'about' => ['array'],
            'about.*' => ['integer', 'exists:people,id'],
            'there' => ['array'],
            'there.*' => ['integer', 'exists:people,id'],
            'pets' => ['array'],
            'pets.*' => ['integer', 'exists:pets,id'],
            'owner_type' => ['nullable', Rule::in(Milestones::TYPES)],
            'owner_id' => ['nullable', 'integer'],
            ...($editing ? [] : $this->photoRules(required: false)),
        ], [
            'title.required' => 'Give it a name, even a short one.',
            'happened_on.before' => 'That date hasn’t happened yet. Future plans go on the calendar.',
            'tribes.required_if' => 'Pick at least one tribe to share it with.',
            ...$this->photoMessages(),
        ]);
    }

    /** @return array<string, mixed> */
    private function photoRules(bool $required): array
    {
        return [
            'photos' => [$required ? 'required' : 'nullable', 'array', 'max:30'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,heic,heif,mp4,mov,m4v,webm', 'max:204800'],
        ];
    }

    /** @return array<string, string> */
    private function photoMessages(): array
    {
        return [
            'photos.required' => 'Choose at least one photo.',
            'photos.*.mimes' => 'Only photos and video clips (MP4, MOV, WebM) can be added.',
            'photos.*.max' => 'Each file can be at most 200 MB.',
        ];
    }

    /**
     * Who a milestone belongs to, checked: only its owner may post it.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?int}
     */
    private function owner(User $user, MomentKind $kind, array $data, ?Moment $existing = null): array
    {
        if (! $kind->isMilestone()) {
            return [null, null];
        }

        $type = $data['owner_type'] ?? null;
        $id = isset($data['owner_id']) ? (int) $data['owner_id'] : null;
        if (! $type || ! $id) {
            throw ValidationException::withMessages(['owner_type' => 'Say whose news this is: yours, your household’s, a tribe’s or an event’s.']);
        }

        // An admin tidying someone's milestone keeps its owner as it was.
        $unchanged = $existing && $existing->owner_type === $type && $existing->owner_id === $id;
        if (! $unchanged && ! Milestones::allows($user, $type, $id)) {
            throw ValidationException::withMessages(['owner_type' => 'Only the person it’s about, an adult in the household, the tribe’s steward or the event’s host can post this news.']);
        }

        return [$type, $id];
    }

    /**
     * @param  Collection<int, mixed>  $about
     * @param  Collection<int, mixed>  $there
     */
    private function syncPeople(Moment $moment, $about, $there): void
    {
        $about = $about->map(fn ($id) => (int) $id)->unique();
        $there = $there->map(fn ($id) => (int) $id)->unique()->diff($about);
        $moment->people()->sync(
            $about->mapWithKeys(fn ($id) => [$id => ['role' => 'about']])
                ->union($there->mapWithKeys(fn ($id) => [$id => ['role' => 'there']]))->all()
        );
    }

    /** Store the uploads into the moment (and its event's album), tagging its people. Returns how many were held. */
    private function addPhotos(Request $request, PhotoStore $store, Moment $moment): int
    {
        $held = 0;
        $people = $moment->people()->pluck('people.id')->all();
        foreach ($request->file('photos') ?? [] as $file) {
            $photo = $store->store($file, $request->user(), ['moment_id' => $moment->id, 'event_id' => $moment->event_id]);
            $photo->people()->syncWithPivotValues($people, ['tagged_by' => $request->user()->id]);
            $held += $photo->isShown() ? 0 : 1;
        }

        return $held;
    }

    private function postedLine(string $done, int $held): string
    {
        return match (true) {
            $held === 0 => $done,
            $held === 1 => "{$done} One photo is being held for a host to check before anyone sees it.",
            default => "{$done} {$held} photos are being held for a host to check before anyone sees them.",
        };
    }

    private function ownerLabel(Moment $moment): string
    {
        return match ($moment->owner_type) {
            'person' => $moment->owner->displayName().'’s news',
            'household' => $moment->owner->name.'’s news',
            'tribe' => 'News from the '.$moment->owner->name.' tribe',
            'event' => 'From '.$moment->owner->title,
            default => '',
        };
    }

    /** @return array<string, mixed> */
    private function formOptions(User $user): array
    {
        $household = $user->person?->household_id;
        $myTribes = Reach::of($user)->tribes;

        return [
            'kinds' => MomentKind::options(),
            'audiences' => collect(Audience::choices())->map(fn ($a) => ['value' => $a, 'label' => Audience::from($a)->label()]),
            'owners' => Milestones::ownersFor($user),
            // The poster's household first, then everyone, so tagging is a tap.
            'people' => Person::query()->orderByRaw('household_id = ? desc', [$household ?? 0])->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName(), 'mine' => $household !== null && $p->household_id === $household]),
            'pets' => Pet::query()->with('household')->orderByRaw('household_id = ? desc', [$household ?? 0])->orderBy('name')->get()
                ->map(fn (Pet $p) => ['id' => $p->id, 'name' => $p->name, 'household' => $p->household->name]),
            'tribes' => Tribe::query()->orderBy('name')->get()->map(fn (Tribe $t) => ['id' => $t->id, 'name' => $t->name,
                'mine' => $myTribes->contains($t->id)]),
            'events' => Event::query()->visibleTo($user)->where('starts_at', '<=', now()->addDay())
                ->orderByDesc('starts_at')->limit(30)->get()
                ->map(fn (Event $e) => ['id' => $e->id, 'title' => $e->title, 'date' => $e->starts_at->toDateString(), 'location' => $e->location]),
        ];
    }
}
