<?php

use App\Mail\EventInvite;
use App\Models\Event;
use App\Models\Person;
use App\Models\User;
use App\Support\Family;
use App\Support\FamilyTree;

function chris(string $first, ?string $note = null): Person
{
    return Person::factory()->create(['first_name' => $first, 'nickname' => 'Chris', 'last_name' => 'Millet', 'name_note' => $note]);
}

it('shows the note only while two people go by the same name', function () {
    $jeffs = chris('Christopher', 'Jeff’s son');
    expect($jeffs->label())->toBe('Chris Millet');

    $other = chris('Christian');
    expect($jeffs->label())->toBe('Chris Millet (Jeff’s son)')
        ->and($other->label())->toBe('Chris Millet')
        ->and($other->sharesName())->toBeTrue();

    $other->update(['nickname' => null]);
    expect($jeffs->label())->toBe('Chris Millet');
});

it('counts remembered relatives, and ignores capitals', function () {
    $elder = Person::factory()->create(['first_name' => 'William', 'nickname' => 'Bill', 'last_name' => 'Millet', 'name_note' => 'the elder']);
    $late = Person::factory()->create(['first_name' => 'bill', 'last_name' => 'Millet', 'deceased' => true]);
    expect($elder->label())->toBe('Bill Millet (the elder)');

    $late->delete();
    expect($elder->label())->toBe('Bill Millet');
});

it('tells them apart in pickers, comments and invitations, but not in their login', function () {
    $jeffs = chris('Christopher', 'Jeff’s son');
    chris('Christian', 'Bill’s son');
    $host = User::factory()->host()->forPerson($jeffs)->create(['name' => $jeffs->displayName()]);

    $this->actingAs($host)->get(route('people.add'))
        ->assertInertia(fn ($page) => $page->where('people', fn ($people) => $people->pluck('name')->sort()->values()->all()
            === ['Chris Millet (Bill’s son)', 'Chris Millet (Jeff’s son)']));

    $event = Event::factory()->create(['host_id' => $host->id]);
    $event->comments()->create(['user_id' => $host->id, 'body' => 'See you there']);

    $this->actingAs($host)->get(route('events.show', $event))
        ->assertInertia(fn ($page) => $page->where('event.host.name', 'Chris Millet (Jeff’s son)')->where('comments.0.author', 'Chris Millet (Jeff’s son)'));
    (new EventInvite($event, $host))->assertSeeInText('Chris Millet (Jeff’s son) would love');
    expect($host->fresh()->name)->toBe('Chris Millet');
});

it('saves the middle name, note and year of death, and shows them on the page', function () {
    $host = User::factory()->host()->forPerson()->create();
    $bill = Person::factory()->create(['first_name' => 'William', 'last_name' => 'Millet', 'birth_date' => '1950-03-02']);

    $this->actingAs($host)->post(route('people.update', $bill), [
        'first_name' => 'William', 'middle_name' => 'Patrick', 'last_name' => 'Millet', 'nickname' => 'Bill Patrick',
        'name_note' => 'Liam’s dad', 'birth_date' => '1950-03-02', 'deceased' => true, 'death_year' => 2010,
    ])->assertSessionHasNoErrors();

    $this->get(route('people.show', $bill))->assertInertia(fn ($page) => $page
        ->where('person.name', 'Bill Patrick Millet')->where('person.first', 'Bill Patrick')
        ->where('person.full_name', 'William Patrick Millet')->where('person.born', 1950)->where('person.died', 2010));

    // Unticking "Remembered" takes the year with it.
    $this->post(route('people.update', $bill), ['first_name' => 'William', 'deceased' => false, 'death_year' => 2010])->assertSessionHasNoErrors();
    expect($bill->fresh()->death_year)->toBeNull();
});

it('lets only hosts record a death', function () {
    $me = User::factory()->forPerson()->create();

    $this->actingAs($me)->post(route('people.update', $me->person_id), ['first_name' => 'Me', 'deceased' => true, 'death_year' => 2020]);
    expect($me->person->fresh())->deceased->toBeFalse()->death_year->toBeNull();
});

it('points out a shared name when adding someone', function () {
    chris('Christian');
    $host = User::factory()->host()->forPerson()->create();

    $this->actingAs($host)->post(route('people.add.store'), ['first_name' => 'Chris', 'last_name' => 'Millet', 'household' => 'none'])
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'goes by that name too'));
});

it('reaches great-grandparents and great-grandchildren in the tree', function () {
    [$elder, $son, $patrick, $liam] = Person::factory()->count(4)->create();
    Family::link($son->id, $elder->id, 'parent');
    Family::link($patrick->id, $son->id, 'parent');
    Family::link($liam->id, $patrick->id, 'parent');

    $label = fn (Person $root, Person $who) => collect(FamilyTree::build($root)['people'])->firstWhere('id', $who->id)['relation_label'] ?? null;
    expect($label($elder, $liam))->toBe('Great-grandchild')->and($label($liam, $elder))->toBe('Great-grandparent');
});
