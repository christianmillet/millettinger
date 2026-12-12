<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\Relationship;
use App\Support\Family;
use App\Support\FamilyTree;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersonController extends Controller
{
    public function show(Request $request, Person $person): Response
    {
        $person->load('household.members');

        return Inertia::render('People/Show', [
            'person' => [
                'id' => $person->id,
                'name' => $person->displayName(),
                'full_name' => trim($person->first_name.' '.$person->last_name),
                'maiden_name' => $person->maiden_name,
                'birth_year' => $person->birth_date?->year,
                'deceased' => $person->deceased,
                'household' => $person->household ? [
                    'name' => $person->household->name,
                    'members' => $person->household->members->reject(fn (Person $p) => $p->id === $person->id)
                        ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName()])->values(),
                ] : null,
            ],
            'relatives' => Relationship::query()->with('relative')->where('person_id', $person->id)->get()
                ->map(fn (Relationship $r) => ['id' => $r->relative_id, 'name' => $r->relative->displayName(), 'relation' => $r->relation])
                ->sortBy('name')->values(),
            'canEditFamily' => $this->canEditFamily($request, $person),
            'relations' => Family::RELATIONS,
            'everyone' => $this->canEditFamily($request, $person)
                ? Person::query()->whereKeyNot($person->id)->orderBy('last_name')->orderBy('first_name')->get()
                    ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName()])
                : [],
        ]);
    }

    public function tree(Request $request, Person $person): Response
    {
        return Inertia::render('People/Tree', [
            'person' => ['id' => $person->id, 'name' => $person->displayName()],
            'graph' => FamilyTree::build($person, $request->user()),
        ]);
    }

    /** Record how someone is related: "{relative} is {person}'s {relation}". */
    public function link(Request $request, Person $person): RedirectResponse
    {
        abort_unless($this->canEditFamily($request, $person), 403);

        $validated = $request->validate([
            'relative_id' => ['required', 'integer', 'exists:people,id', Rule::notIn([$person->id])],
            'relation' => ['required', Rule::in(Family::RELATIONS)],
        ], ['relation.in' => 'Choose how they are related.']);

        Family::link($person->id, (int) $validated['relative_id'], $validated['relation'], $request->user()->id);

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

    /** People keep their own family and their household's; hosts and admins keep anyone's. */
    private function canEditFamily(Request $request, Person $person): bool
    {
        $user = $request->user();
        $me = $user->person;

        return $user->canHost()
            || ($me && ($me->id === $person->id || ($me->household_id !== null && $me->household_id === $person->household_id)));
    }
}
