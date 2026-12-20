<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Pet;
use App\Support\PictureCheck;
use App\Support\Timeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A pet's small page and story. Pets belong to a household and stay off the
 * family tree; an adult in the household (or a host) looks after the page.
 */
class PetController extends Controller
{
    public function show(Request $request, Pet $pet): Response
    {
        $user = $request->user();
        $pet->load('household.members');

        return Inertia::render('Pets/Show', [
            'pet' => [
                ...$pet->chip(),
                'breed' => $pet->breed,
                'bio' => $pet->bio,
                'born' => $pet->born_on?->format('F j, Y'),
                'joined' => $pet->joined_on?->format('F j, Y'),
                'died' => $pet->died_on?->format('F j, Y'),
                'household' => [
                    'name' => $pet->household->name,
                    'members' => $pet->household->members->map(fn ($p) => ['id' => $p->id, 'name' => $p->displayName(), 'avatar' => $p->avatarUrl()])->values(),
                ],
            ],
            'story' => Timeline::for($user, fn ($q) => $q->whereHas('pets', fn ($x) => $x->whereKey($pet->id)), false, 200),
            'canEdit' => $pet->canBeEditedBy($user),
        ]);
    }

    public function create(Request $request): Response
    {
        $household = $this->household($request);

        return Inertia::render('Pets/Form', ['pet' => null, 'household' => ['id' => $household->id, 'name' => $household->name]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = $this->household($request);
        PictureCheck::ensure($request->file('avatar'));
        $pet = $household->pets()->create([...$this->validated($request), 'created_by' => $request->user()->id]);
        $this->saveAvatar($request, $pet);

        return redirect()->route('pets.show', $pet)->with('status', "{$pet->name} has a page.");
    }

    public function edit(Request $request, Pet $pet): Response
    {
        abort_unless($pet->canBeEditedBy($request->user()), 403);

        return Inertia::render('Pets/Form', [
            'pet' => [
                'id' => $pet->id, 'name' => $pet->name, 'species' => $pet->species, 'breed' => $pet->breed, 'bio' => $pet->bio,
                'born_on' => $pet->born_on?->toDateString(), 'joined_on' => $pet->joined_on?->toDateString(),
                'died_on' => $pet->died_on?->toDateString(), 'avatar' => $pet->avatarUrl(),
            ],
            'household' => ['id' => $pet->household_id, 'name' => $pet->household->name],
        ]);
    }

    public function update(Request $request, Pet $pet): RedirectResponse
    {
        abort_unless($pet->canBeEditedBy($request->user()), 403);
        $pet->update($this->validated($request));
        $this->saveAvatar($request, $pet);

        return redirect()->route('pets.show', $pet)->with('status', 'Saved.');
    }

    public function avatar(Pet $pet): StreamedResponse
    {
        abort_unless($pet->avatar_path && Storage::disk('local')->exists($pet->avatar_path), 404);

        return Storage::disk('local')->response($pet->avatar_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** The household the new pet joins: the viewer's own, or (for a host) the one named. */
    private function household(Request $request): Household
    {
        $user = $request->user();
        $id = $user->canHost() && $request->integer('household') ? $request->integer('household') : $user->person?->household_id;
        abort_unless($id, 404, 'Join a household first, then add its pets.');
        $household = Household::findOrFail($id);
        abort_unless($user->canHost() || $user->person->isAdult(), 403);

        return $household;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return collect($request->validate([
            'name' => ['required', 'string', 'max:80'],
            'species' => ['nullable', 'string', 'max:40'],
            'breed' => ['nullable', 'string', 'max:80'],
            'born_on' => ['nullable', 'date', 'before:tomorrow'],
            'joined_on' => ['nullable', 'date', 'before:tomorrow'],
            'died_on' => ['nullable', 'date', 'before:tomorrow'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'avatar' => ['nullable', 'image', 'max:10240'],
        ], ['name.required' => 'What’s their name?']))->except('avatar')->all();
    }

    private function saveAvatar(Request $request, Pet $pet): void
    {
        if (! $request->hasFile('avatar')) {
            return;
        }
        PictureCheck::ensure($request->file('avatar'));
        $old = $pet->avatar_path;
        $pet->update(['avatar_path' => $request->file('avatar')->store('pets', 'local')]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }
}
