<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\AddPersonRequest;
use App\Mail\SignInLink;
use App\Models\Household;
use App\Models\Person;
use App\Models\Tribe;
use App\Models\User;
use App\Support\Family;
use App\Support\FamilyHints;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How hosts and admins put the family on the site: one person at a time,
 * into a household (new or existing), linked to a relative, placed in tribes,
 * and, when they have an email, given a login and a welcome email.
 */
class AddPersonController extends Controller
{
    public function create(Request $request): Response
    {
        abort_unless($request->user()->canHost(), 403);

        return Inertia::render('People/Add', [
            'households' => Household::query()->withCount('members')->orderBy('name')->get()
                ->map(fn (Household $h) => ['id' => $h->id, 'name' => $h->name, 'size' => $h->members_count,
                    'place' => collect([$h->city, $h->state])->filter()->join(', ')]),
            'people' => Person::query()->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label(), 'household_id' => $p->household_id]),
            'tribes' => Tribe::query()->orderBy('name')->get(['id', 'name']),
            'relations' => collect(Family::RELATIONS)->map(fn (string $r) => ['value' => $r, 'label' => ucfirst(Family::SINGULAR[$r])])->values(),
            'recent' => Person::query()->latest('id')->limit(8)->get()
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label()]),
        ]);
    }

    /** Who else a new person is probably related to, if they are "the {relation} of {relative}". */
    public function hints(Request $request): JsonResponse
    {
        abort_unless($request->user()->canHost(), 403);

        $data = $request->validate([
            'relative_id' => ['required', 'integer', 'exists:people,id'],
            'relation' => ['required', Rule::in(Family::RELATIONS)],
        ]);

        return response()->json(FamilyHints::through(null, (int) $data['relative_id'], Family::inverse($data['relation'])));
    }

    public function store(AddPersonRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $sent = false;

        $person = DB::transaction(function () use ($data, $request, &$sent) {
            $householdId = match ($data['household']) {
                'existing' => $data['household_id'],
                'new' => Household::create(['name' => $data['household_name'], 'city' => $data['city'] ?? null, 'state' => $data['state'] ?? null])->id,
                default => null,
            };

            $person = Person::create([
                ...collect($data)->only(['first_name', 'middle_name', 'last_name', 'nickname', 'name_note', 'maiden_name', 'email', 'phone', 'birth_date'])->all(),
                'deceased' => (bool) ($data['deceased'] ?? false),
                'death_year' => ($data['deceased'] ?? false) ? ($data['death_year'] ?? null) : null,
                'household_id' => $householdId,
                'created_by' => $request->user()->id,
            ]);

            if (! empty($data['relative_id'])) {
                $offers = FamilyHints::through($person, (int) $data['relative_id'], Family::inverse($data['relation']));
                Family::link((int) $data['relative_id'], $person->id, $data['relation'], $request->user()->id);
                FamilyHints::accept($person, $offers, $data['also'] ?? [], $request->user()->id);
            }

            if (! empty($data['tribes'])) {
                $person->tribes()->attach($data['tribes']);
            }

            if (($data['login'] ?? false) && $person->email && ! $person->deceased) {
                $user = User::create(['name' => $person->displayName(), 'email' => $person->email, 'person_id' => $person->id, 'role' => Role::Member]);
                if ($data['send_link'] ?? false) {
                    Mail::to($user->email)->send(new SignInLink($user, SignInLink::JOIN));
                    $sent = true;
                }
            }

            return $person;
        });

        $alike = $person->sharesName() && ! $person->name_note
            ? ' Someone else here goes by that name too; a "Tell apart by" note on their page will show who is who.' : '';

        return to_route('people.add')->with('status', $person->label().' is on the site.'.$alike.($sent ? ' A welcome email is on its way to them.' : ''));
    }
}
