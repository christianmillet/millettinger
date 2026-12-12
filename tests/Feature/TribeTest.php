<?php

use App\Models\Event;
use App\Models\Person;
use App\Models\Tribe;
use App\Models\User;
use App\Support\GuestList;
use Inertia\Testing\AssertableInertia as Assert;

it('counts everyone in the smaller tribes as part of the bigger one', function () {
    $top = Tribe::factory()->create(['name' => 'Ettinger']);
    $illinois = Tribe::factory()->create(['name' => 'Ettinger Illinois', 'parent_id' => $top->id]);
    $springfield = Tribe::factory()->create(['name' => 'Springfield', 'parent_id' => $illinois->id]);
    [$a, $b, $c] = Person::factory()->count(3)->create();
    $top->members()->attach($a);
    $illinois->members()->attach($b);
    $springfield->members()->attach($c);

    expect($top->everyoneIds()->sort()->values()->all())->toBe(collect([$a->id, $b->id, $c->id])->sort()->values()->all())
        ->and($illinois->everyoneIds())->toHaveCount(2)
        ->and($springfield->ancestors()->pluck('name')->all())->toBe(['Ettinger', 'Ettinger Illinois'])
        ->and($top->slug)->toBe('ettinger');
});

it('invites a whole tribe, sub-tribes included', function () {
    $top = Tribe::factory()->create();
    $sub = Tribe::factory()->create(['parent_id' => $top->id]);
    $top->members()->attach(Person::factory()->create());
    $sub->members()->attach(Person::factory()->count(2)->create());
    $event = Event::factory()->create();

    GuestList::set($event, ['tribes' => [$top->id]]);

    expect($event->rsvps()->count())->toBe(3);
});

it('relates tribes both ways and unlinks them', function () {
    $millet = Tribe::factory()->create(['name' => 'Millet']);
    $lopez = Tribe::factory()->create(['name' => 'Lopez']);

    Tribe::relate($millet, $lopez, 'In-laws');

    expect($millet->related()->pluck('name')->all())->toBe(['Lopez'])
        ->and($lopez->related()->first()->pivot->note)->toBe('In-laws');

    Tribe::unrelate($lopez, $millet);
    expect($millet->related()->count())->toBe(0);
});

it('lets a steward add people, a sub-tribe and a related tribe', function () {
    $user = User::factory()->forPerson()->create();
    $tribe = Tribe::factory()->create();
    $tribe->members()->attach($user->person_id, ['is_steward' => true]);
    $other = Tribe::factory()->create();
    $newcomer = Person::factory()->create();

    $this->actingAs($user)->post(route('tribes.members.store', $tribe), ['people' => [$newcomer->id]])->assertRedirect();
    $this->actingAs($user)->post(route('tribes.related.store', $tribe), ['related_id' => $other->id])->assertRedirect();
    $this->actingAs($user)->post(route('tribes.store'), ['name' => 'The cousins', 'parent_id' => $tribe->id])->assertRedirect();

    $sub = Tribe::where('name', 'The cousins')->sole();
    expect($tribe->members()->whereKey($newcomer->id)->exists())->toBeTrue()
        ->and($tribe->related()->count())->toBe(1)
        ->and($sub->parent_id)->toBe($tribe->id)
        ->and($sub->isSteward($user))->toBeTrue();
});

it('keeps non-stewards from changing a tribe', function () {
    $user = User::factory()->forPerson()->create();
    $tribe = Tribe::factory()->create();
    $tribe->members()->attach($user->person_id);

    $this->actingAs($user)->post(route('tribes.members.store', $tribe), ['people' => [Person::factory()->create()->id]])->assertForbidden();
    $this->actingAs($user)->post(route('tribes.update', $tribe), ['name' => 'Mine now'])->assertForbidden();
    $this->actingAs($user)->post(route('tribes.store'), ['name' => 'Top tribe'])->assertForbidden();
});

it('lets someone leave a tribe themselves', function () {
    $user = User::factory()->forPerson()->create();
    $tribe = Tribe::factory()->create();
    $tribe->members()->attach($user->person_id);

    $this->actingAs($user)->delete(route('tribes.members.destroy', [$tribe, $user->person_id]))->assertRedirect();

    expect($tribe->members()->count())->toBe(0);
});

it('won’t put a tribe inside its own sub-tribe', function () {
    $admin = User::factory()->admin()->create();
    $top = Tribe::factory()->create();
    $sub = Tribe::factory()->create(['parent_id' => $top->id]);

    $this->actingAs($admin)->post(route('tribes.update', $top), ['name' => $top->name, 'parent_id' => $sub->id])
        ->assertSessionHasErrors('parent_id');
});

it('shows a tribe page with its people and smaller tribes', function () {
    $user = User::factory()->forPerson()->create();
    $top = Tribe::factory()->create();
    $sub = Tribe::factory()->create(['parent_id' => $top->id]);
    $sub->members()->attach($user->person_id);

    $this->actingAs($user)->get(route('tribes.show', $top))->assertInertia(fn (Assert $page) => $page
        ->component('Tribes/Show')
        ->has('people', 1)
        ->where('people.0.sub.0', $sub->name)
        ->has('tribe.children', 1)
        ->where('isMember', true)
        ->where('canManage', false));
});
