<?php

namespace App\Http\Controllers;

use App\Enums\RsvpStatus;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Relationship;
use App\Support\Birthdays;
use App\Support\Circles;
use App\Support\Family;
use App\Support\FamilyHints;
use App\Support\FamilyTree;
use App\Support\PictureCheck;
use App\Support\Timeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A person's page, after TrojanConnect's member page: the hero, a line about
 * them, how to reach them, their household, a family strip with "+ Add
 * family", their photos, and the events they've been part of.
 */
class PersonController extends Controller
{
    /** Order the family strip reads in: the closest first. */
    private const STRIP = ['spouse', 'parent', 'child', 'sibling', 'grandparent', 'grandchild', 'aunt_uncle', 'niece_nephew', 'cousin'];

    private const STRIP_LABELS = [
        'spouse' => 'Spouse', 'parent' => 'Parents', 'child' => 'Children', 'sibling' => 'Siblings',
        'grandparent' => 'Grandparents', 'grandchild' => 'Grandchildren', 'aunt_uncle' => 'Aunts & uncles',
        'niece_nephew' => 'Nieces & nephews', 'cousin' => 'Cousins',
    ];

    public function me(Request $request): RedirectResponse
    {
        $personId = $request->user()->person_id;

        return $personId ? redirect()->route('people.show', $personId) : redirect()->route('home');
    }

    public function show(Request $request, Person $person): Response
    {
        $user = $request->user();
        $person->load(['household.members', 'household.pets']);
        $isOwner = $user->person_id === $person->id;
        $canEditFamily = $this->canEditFamily($request, $person);

        $relatives = Relationship::query()->with('relative')->where('person_id', $person->id)->get();
        $family = collect(self::STRIP)
            ->map(fn (string $relation) => [
                'relation' => $relation,
                'label' => self::STRIP_LABELS[$relation],
                'people' => $relatives->where('relation', $relation)->map(fn (Relationship $r) => [
                    'id' => $r->relative_id,
                    'name' => $r->relative->label(),
                    'avatar' => $r->relative->avatarUrl(),
                    'deceased' => $r->relative->deceased,
                ])->sortBy('name')->values(),
            ])
            ->filter(fn (array $group) => $group['people']->isNotEmpty())
            ->values();

        $photos = Photo::query()->visibleTo($user)->with('event')
            ->whereHas('people', fn ($q) => $q->where('people.id', $person->id))
            ->latest()->limit(24)->get();

        $events = Event::query()->visibleTo($user)
            ->whereHas('rsvps', fn ($q) => $q->where('person_id', $person->id))
            ->with(['rsvps' => fn ($q) => $q->where('person_id', $person->id)])
            ->withCount('photos')
            ->orderByDesc('starts_at')->limit(30)->get();
        $eventCard = fn (Event $e) => [
            'id' => $e->id,
            'title' => $e->title,
            'starts_at' => $e->starts_at->toIso8601String(),
            'location' => $e->location,
            'cover_url' => $e->coverUrl(),
            'status' => $e->rsvps->first()?->status->value,
            'photos' => $e->photos_count,
        ];

        $household = $person->household;

        // Their story: the moments they're in and the events they went to, newest first.
        $story = Timeline::for(
            $user,
            fn ($q) => $q->whereHas('people', fn ($p) => $p->whereKey($person->id)),
            fn ($q) => $q->whereHas('rsvps', fn ($r) => $r->where('person_id', $person->id)->where('status', RsvpStatus::Yes->value)),
            200,
        );

        return Inertia::render('People/Show', [
            'mine' => $isOwner ? $this->mine($request, $person) : null,
            'person' => [
                'id' => $person->id,
                'name' => $person->label(),
                'first' => $person->shortName(),
                'full_name' => $person->fullName(),
                'maiden_name' => $person->maiden_name,
                'avatar' => $person->avatarUrl(),
                'birthday' => $person->birth_date?->format('F j'),
                'born' => $person->birth_date?->year,
                'deceased' => $person->deceased,
                'died' => $person->death_year ?? $person->death_date?->year,
                'bio' => $person->bio,
                'email' => $person->email,
                'phone' => $person->phone,
                'place' => $household ? collect([$household->city, $household->state])->filter()->join(', ') : null,
                'household_id' => $household?->id,
                'household' => $household ? [
                    'name' => $household->name,
                    'members' => $household->members->reject(fn (Person $p) => $p->id === $person->id)
                        ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label(), 'avatar' => $p->avatarUrl()])->values(),
                ] : null,
            ],
            'family' => $family,
            'hints' => $canEditFamily ? FamilyHints::for($person) : [],
            'story' => $story,
            'pets' => $household ? $household->pets->map->chip()->values() : [],
            'canAddPet' => $household && ($user->canHost() || ($user->person?->household_id === $household->id && $user->person->isAdult())),
            'tribes' => $person->tribes()->with('parent')->orderBy('name')->get()
                ->map(fn ($t) => [...$t->chip(), 'parent' => $t->parent?->name]),
            'familyCount' => $relatives->pluck('relative_id')->unique()->count(),
            'photos' => $photos->map(fn (Photo $p) => $p->card()),
            'upcoming' => $events->filter(fn (Event $e) => $e->starts_at->isFuture())->sortBy('starts_at')->values()
                ->filter(fn (Event $e) => $e->rsvps->first()?->status !== RsvpStatus::No)->map($eventCard)->values(),
            'past' => $events->filter(fn (Event $e) => ! $e->starts_at->isFuture())
                ->filter(fn (Event $e) => $e->rsvps->first()?->status === RsvpStatus::Yes)->map($eventCard)->values(),
            'isOwner' => $isOwner,
            'canEditFamily' => $canEditFamily,
            'canEditProfile' => $isOwner || $user->canHost(),
            'relations' => collect(Family::RELATIONS)->map(fn (string $r) => ['value' => $r, 'label' => self::STRIP_LABELS[$r]])->values(),
            'everyone' => $canEditFamily
                ? Person::query()->whereKeyNot($person->id)->orderBy('last_name')->orderBy('first_name')->get()
                    ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label()])
                : [],
        ]);
    }

    /**
     * What the owner sees on their own page: their circles' news, filtered
     * to what matters to them, so the site can grow without burying them.
     *
     * @return array<string, mixed>
     */
    private function mine(Request $request, Person $me): array
    {
        $user = $request->user();
        $circle = Circles::of($me)->everyone();
        $myEvents = Event::query()->visibleTo($user)->whereHas('rsvps', fn ($q) => $q->where('person_id', $me->id));

        $waiting = (clone $myEvents)->where('status', 'published')->where('starts_at', '>', now())
            ->whereHas('rsvps', fn ($q) => $q->where('person_id', $me->id)->where('status', RsvpStatus::Pending->value))
            ->orderBy('starts_at')->get();

        $photos = Photo::query()->visibleTo($user)->with('event')
            ->where('created_at', '>=', now()->subDays(45))
            ->where(fn ($q) => $q->whereIn('event_id', (clone $myEvents)->select('id'))
                ->orWhereHas('people', fn ($p) => $p->whereIn('people.id', $circle)))
            ->latest()->limit(12)->get();

        $comments = Comment::query()->with(['user', 'commentable'])
            ->where('commentable_type', 'event')
            ->whereIn('commentable_id', (clone $myEvents)->select('id'))
            ->where('user_id', '!=', $user->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->latest()->limit(6)->get();

        $birthdays = Birthdays::within($circle, 45, $me->id);

        // A trail of what moved them, across every event.
        $loved = Photo::query()->visibleTo($user)->with('event')->where('kind', 'photo')
            ->join('hearts', fn ($j) => $j->on('hearts.photo_id', '=', 'photos.id')->where('hearts.user_id', $user->id))
            ->select('photos.*')->orderByDesc('hearts.created_at')->limit(12)->get();

        return [
            'waiting' => $waiting->map(fn (Event $e) => ['id' => $e->id, 'title' => $e->title, 'starts_at' => $e->starts_at->toIso8601String(),
                'cover_url' => $e->coverUrl(), 'location' => $e->location]),
            'photos' => $photos->map(fn (Photo $p) => $p->card()),
            'loved' => $loved->map(fn (Photo $p) => $p->card()),
            'comments' => $comments->map(fn (Comment $c) => [...$c->card($user), 'event' => ['id' => $c->commentable_id, 'title' => $c->commentable?->title]]),
            'birthdays' => $birthdays,
            'circleSize' => $circle->count() - 1,
        ];
    }

    public function tree(Request $request, Person $person): Response
    {
        return Inertia::render('People/Tree', [
            'person' => ['id' => $person->id, 'name' => $person->label(), 'avatar' => $person->avatarUrl()],
            'graph' => FamilyTree::build($person, $request->user()),
        ]);
    }

    public function edit(Request $request, Person $person): Response
    {
        abort_unless($this->canEditProfile($request, $person), 403);

        return Inertia::render('People/Edit', [
            'person' => [
                'id' => $person->id,
                'first_name' => $person->first_name,
                'middle_name' => $person->middle_name,
                'last_name' => $person->last_name,
                'nickname' => $person->nickname,
                'name_note' => $person->name_note,
                'shares_name' => $person->sharesName(),
                'maiden_name' => $person->maiden_name,
                'birth_date' => $person->birth_date?->toDateString(),
                'email' => $person->email,
                'phone' => $person->phone,
                'bio' => $person->bio,
                'avatar' => $person->avatarUrl(),
                'household_id' => $person->household_id,
                'deceased' => $person->deceased,
                'death_year' => $person->death_year,
            ],
            'households' => $request->user()->canHost()
                ? Household::query()->orderBy('name')->get(['id', 'name'])
                : null,
        ]);
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        abort_unless($this->canEditProfile($request, $person), 403);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'name_note' => ['nullable', 'string', 'max:40'],
            'maiden_name' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date', 'before:tomorrow'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'household_id' => ['nullable', 'integer', 'exists:households,id'],
            'deceased' => ['boolean'],
            'death_year' => ['nullable', 'integer', 'min:1500', 'max:'.now()->year],
            'avatar' => ['nullable', 'image', 'max:10240'],
        ], [
            'first_name.required' => 'A first name is needed.',
            'avatar.image' => 'The picture has to be an image.',
        ]);

        PictureCheck::ensure($request->file('avatar'));

        // Only hosts and admins move people between households or mark them remembered.
        $except = $request->user()->canHost() ? ['avatar'] : ['avatar', 'household_id', 'deceased', 'death_year'];
        $person->update(collect($validated)->except($except)->all());

        if (! $person->deceased && $person->death_year !== null) {
            $person->update(['death_year' => null]);
        }

        if ($request->hasFile('avatar')) {
            $old = $person->avatar_path;
            $person->update(['avatar_path' => $request->file('avatar')->store('avatars', 'local')]);
            if ($old) {
                Storage::disk('local')->delete($old);
            }
        }

        if ($person->user && $person->user->name !== $person->displayName()) {
            $person->user->update(['name' => $person->displayName()]);
        }

        return redirect()->route('people.show', $person)->with('status', 'Saved.');
    }

    public function avatar(Person $person): StreamedResponse
    {
        abort_unless($person->avatar_path && Storage::disk('local')->exists($person->avatar_path), 404);

        return Storage::disk('local')->response($person->avatar_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Record how someone is related: "{relative} is {person}'s {relation}". */
    public function link(Request $request, Person $person): RedirectResponse
    {
        abort_unless($this->canEditFamily($request, $person), 403);

        $validated = $request->validate([
            'relative_id' => ['nullable', 'required_without:new_first_name', 'integer', 'exists:people,id', Rule::notIn([$person->id])],
            'new_first_name' => ['nullable', 'required_without:relative_id', 'string', 'max:80'],
            'new_last_name' => ['nullable', 'string', 'max:80'],
            'relation' => ['required', Rule::in(Family::RELATIONS)],
            'also' => ['array'],
            'also.*.relative_id' => ['required', 'integer'],
            'also.*.relation' => ['required', Rule::in(Family::RELATIONS)],
        ], [
            'relation.in' => 'Choose how they are related.',
            'relative_id.required_without' => 'Pick someone, or type the name of someone new.',
            'new_first_name.required_without' => 'Pick someone, or type the name of someone new.',
        ]);

        // Someone not on the site yet is added as a person without a login, like TrojanConnect's "family-only" people.
        $relativeId = $validated['relative_id'] ?? Person::create([
            'first_name' => $validated['new_first_name'],
            'last_name' => $validated['new_last_name'] ?? $person->last_name,
            'created_by' => $request->user()->id,
        ])->id;

        $offers = FamilyHints::through($person, (int) $relativeId, $validated['relation']);
        Family::link($person->id, (int) $relativeId, $validated['relation'], $request->user()->id);
        FamilyHints::accept($person, $offers, $validated['also'] ?? [], $request->user()->id);

        return back()->with('status', 'Family link added.');
    }

    public function unlink(Request $request, Person $person): RedirectResponse
    {
        abort_unless($this->canEditFamily($request, $person), 403);

        $validated = $request->validate([
            'relative_id' => ['required', 'integer'],
            'relation' => ['required', Rule::in(Family::RELATIONS)],
        ]);

        Family::unlink($person->id, (int) $validated['relative_id'], $validated['relation']);

        return back()->with('status', 'Family link removed.');
    }

    /** Who else becomes likely family if "{relative} is {person}'s {relation}" is added. */
    public function hints(Request $request, Person $person): JsonResponse
    {
        abort_unless($this->canEditFamily($request, $person), 403);

        $data = $request->validate([
            'relative_id' => ['required', 'integer', 'exists:people,id', Rule::notIn([$person->id])],
            'relation' => ['required', Rule::in(Family::RELATIONS)],
        ]);

        return response()->json(FamilyHints::through($person, (int) $data['relative_id'], $data['relation']));
    }

    public function dismissHint(Request $request, Person $person): RedirectResponse
    {
        abort_unless($this->canEditFamily($request, $person), 403);

        $data = $request->validate([
            'relative_id' => ['required', 'integer', 'exists:people,id'],
            'relation' => ['required', Rule::in(Family::RELATIONS)],
        ]);

        FamilyHints::dismiss($person->id, (int) $data['relative_id'], $data['relation'], $request->user()->id);

        return back()->with('status', 'Okay, that won’t be suggested again.');
    }

    /** People keep their own family and their household's; hosts and admins keep anyone's. */
    private function canEditFamily(Request $request, Person $person): bool
    {
        $user = $request->user();
        $me = $user->person;

        return $user->canHost()
            || ($me && ($me->id === $person->id || ($me->household_id !== null && $me->household_id === $person->household_id)));
    }

    /** People edit their own page and their household's (a parent for a child); hosts and admins any. */
    private function canEditProfile(Request $request, Person $person): bool
    {
        return $this->canEditFamily($request, $person);
    }
}
