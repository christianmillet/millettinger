<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Person;
use App\Models\Tribe;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Family section, in place of TrojanConnect's Social home: instead of
 * classes and decades, the households and everyone in them, the tribes of
 * friends, and the way into the tree.
 */
class FamilyController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $person = fn (Person $p) => [
            'id' => $p->id,
            'name' => $p->displayName(),
            'avatar' => $p->avatarUrl(),
            'deceased' => $p->deceased,
            'born' => $p->birth_date?->year,
        ];

        return Inertia::render('Family/Index', [
            'households' => Household::query()->with(['members' => fn ($q) => $q->orderBy('birth_date')])->orderBy('name')->get()
                ->map(fn (Household $h) => [
                    'id' => $h->id,
                    'name' => $h->name,
                    'place' => collect([$h->city, $h->state])->filter()->join(', '),
                    'members' => $h->members->map($person),
                ]),
            'people' => Person::query()
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")->orWhere('nickname', 'like', "%{$search}%")
                    ->orWhere('maiden_name', 'like', "%{$search}%")))
                ->orderBy('last_name')->orderBy('first_name')->get()->map($person),
            'tribes' => Tribe::query()->withCount('members')->orderBy('name')->get()
                ->map(fn (Tribe $g) => [...$g->chip(), 'count' => $g->everyoneIds()->count(), 'parent_id' => $g->parent_id]),
            'q' => $search,
            'me' => $request->user()->person_id,
            'canAdd' => $request->user()->canHost(),
        ]);
    }
}
