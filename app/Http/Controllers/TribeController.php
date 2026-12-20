<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Tribe;
use App\Support\Birthdays;
use App\Support\PictureCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tribes: the family's circles, each with its own page, in the spirit of
 * TrojanConnect's class page. A tribe page gathers everyone in the tribe and
 * its sub-tribes, what they are going to, their photos and their birthdays.
 * Any signed-in member can look; a tribe's stewards (or an admin) shape it.
 */
class TribeController extends Controller
{
    public function index(Request $request): Response
    {
        $tribes = Tribe::query()->withCount('members')->orderBy('name')->get();
        $mine = $request->user()->person?->tribes()->pluck('tribes.id') ?? collect();

        $node = function (Tribe $t) use (&$node, $tribes, $mine) {
            return [
                ...$t->chip(),
                'description' => $t->description,
                'count' => $t->everyoneIds()->count(),
                'mine' => $mine->contains($t->id),
                'children' => $tribes->where('parent_id', $t->id)->values()->map($node)->all(),
            ];
        };

        return Inertia::render('Tribes/Index', [
            'tribes' => $tribes->whereNull('parent_id')->values()->map($node),
            'canCreate' => $request->user()->canHost(),
        ]);
    }

    public function show(Request $request, Tribe $tribe): Response
    {
        $user = $request->user();
        $everyone = $tribe->everyoneIds();
        $children = $tribe->children()->get();

        // Which sub-tribe each person is in, so the roster can say so.
        $subOf = [];
        foreach ($children as $child) {
            foreach ($child->everyoneIds() as $id) {
                $subOf[$id][] = $child->name;
            }
        }
        $stewards = $tribe->members()->wherePivot('is_steward', true)->pluck('people.id');

        $people = Person::query()->whereIn('id', $everyone)->orderBy('last_name')->orderBy('first_name')->get()
            ->map(fn (Person $p) => [
                'id' => $p->id,
                'name' => $p->displayName(),
                'avatar' => $p->avatarUrl(),
                'deceased' => $p->deceased,
                'sub' => $subOf[$p->id] ?? [],
                'steward' => $stewards->contains($p->id),
            ]);

        $events = Event::query()->visibleTo($user)
            ->with(['rsvps' => fn ($q) => $q->where('person_id', $user->person_id ?? 0)])
            ->where(fn ($q) => $q->whereHas('rsvps', fn ($r) => $r->whereIn('person_id', $everyone))
                ->orWhereHas('invitations', fn ($i) => $i->where('invitee_type', 'tribe')->where('invitee_id', $tribe->id)));

        $photos = Photo::query()->visibleTo($user)->with('event')
            ->where(fn ($q) => $q->whereHas('people', fn ($p) => $p->whereIn('people.id', $everyone))
                ->orWhereIn('uploaded_by', fn ($u) => $u->select('id')->from('users')->whereIn('person_id', $everyone)))
            ->latest()->limit(24)->get();

        $canManage = $tribe->isSteward($user);

        return Inertia::render('Tribes/Show', [
            'tribe' => [
                ...$tribe->chip(),
                'description' => $tribe->description,
                'ancestors' => $tribe->ancestors()->map->chip()->values(),
                'children' => $children->map(fn (Tribe $c) => [...$c->chip(), 'count' => $c->everyoneIds()->count()]),
                'related' => $tribe->related()->get()->map(fn (Tribe $r) => [...$r->chip(), 'note' => $r->pivot->note]),
                'own_members' => $tribe->members()->pluck('people.id'),
            ],
            'people' => $people,
            'upcoming' => (clone $events)->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at')->limit(8)->get()->map->card(),
            'past' => (clone $events)->where('starts_at', '<', now()->startOfDay())->latest('starts_at')->limit(6)->get()->map->card(),
            'photos' => $photos->map(fn (Photo $p) => $p->card()),
            'birthdays' => Birthdays::within($everyone, 60),
            'isMember' => $user->person_id !== null && $everyone->contains($user->person_id),
            'canManage' => $canManage,
            'everyone' => $canManage ? Person::query()->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName()]) : [],
            'otherTribes' => $canManage ? Tribe::query()->whereKeyNot($tribe->id)->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $parent = $request->integer('parent_id') ? Tribe::findOrFail($request->integer('parent_id')) : null;
        abort_unless($parent ? $parent->isSteward($request->user()) : $request->user()->canHost(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $tribe = Tribe::create([...$data, 'parent_id' => $parent?->id, 'created_by' => $request->user()->id]);

        // Whoever starts a tribe looks after it.
        if ($request->user()->person_id) {
            $tribe->members()->attach($request->user()->person_id, ['is_steward' => true]);
        }

        return to_route('tribes.show', $tribe)->with('status', "{$tribe->name} is started. Add its people.");
    }

    public function update(Request $request, Tribe $tribe): RedirectResponse
    {
        abort_unless($tribe->isSteward($request->user()), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('tribes', 'id'), Rule::notIn($tribe->selfAndDescendantIds()->all())],
            'cover' => ['nullable', 'image', 'max:15360'],
        ], ['parent_id.not_in' => 'A tribe can’t sit inside itself or one of its own sub-tribes.']);

        PictureCheck::ensure($request->file('cover'), 'cover');
        $tribe->update(collect($data)->except('cover')->all());

        if ($request->hasFile('cover')) {
            $old = $tribe->cover_path;
            $tribe->update(['cover_path' => $request->file('cover')->store('tribes', 'local')]);
            if ($old) {
                Storage::disk('local')->delete($old);
            }
        }

        return back()->with('status', 'Saved.');
    }

    /** Add people to the tribe, or make someone a steward. */
    public function addMembers(Request $request, Tribe $tribe): RedirectResponse
    {
        abort_unless($tribe->isSteward($request->user()), 403);

        $data = $request->validate([
            'people' => ['required', 'array', 'min:1'],
            'people.*' => ['integer', 'exists:people,id'],
            'steward' => ['boolean'],
        ]);

        foreach ($data['people'] as $id) {
            $tribe->members()->syncWithoutDetaching([$id => ['is_steward' => (bool) ($data['steward'] ?? false)]]);
        }

        return back()->with('status', count($data['people']) === 1 ? 'Added.' : count($data['people']).' people added.');
    }

    public function removeMember(Request $request, Tribe $tribe, Person $person): RedirectResponse
    {
        abort_unless($tribe->isSteward($request->user()) || $request->user()->person_id === $person->id, 403);

        $tribe->members()->detach($person->id);

        return back()->with('status', "{$person->displayName()} is no longer in {$tribe->name}.");
    }

    public function relate(Request $request, Tribe $tribe): RedirectResponse
    {
        abort_unless($tribe->isSteward($request->user()), 403);

        $data = $request->validate([
            'related_id' => ['required', 'integer', 'exists:tribes,id', Rule::notIn([$tribe->id])],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        Tribe::relate($tribe, Tribe::findOrFail($data['related_id']), $data['note'] ?? null);

        return back()->with('status', 'Linked.');
    }

    public function unrelate(Request $request, Tribe $tribe, Tribe $other): RedirectResponse
    {
        abort_unless($tribe->isSteward($request->user()), 403);

        Tribe::unrelate($tribe, $other);

        return back()->with('status', 'Unlinked.');
    }

    public function cover(Tribe $tribe): StreamedResponse
    {
        abort_unless($tribe->cover_path && Storage::disk('local')->exists($tribe->cover_path), 404);

        return Storage::disk('local')->response($tribe->cover_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
