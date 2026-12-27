<?php

use App\Models\Person;
use App\Models\Relationship;
use App\Models\User;
use App\Support\Family;
use App\Support\FamilyHints;

/** Chris, a host, whose father is Bill the elder. A younger Bill of the same name is on the site too. */
beforeEach(function () {
    $this->chris = Person::factory()->create(['first_name' => 'Chris', 'last_name' => 'Millet', 'nickname' => null]);
    $this->bill = Person::factory()->create(['first_name' => 'William', 'last_name' => 'Millet', 'nickname' => 'Bill']);
    $this->youngBill = Person::factory()->create(['first_name' => 'William', 'last_name' => 'Millet', 'nickname' => 'Bill']);
    Family::link($this->chris->id, $this->bill->id, 'parent');
    $this->host = User::factory()->host()->forPerson($this->chris)->create();
    $this->parentsOf = fn (Person $p) => Relationship::where(['person_id' => $p->id, 'relation' => 'parent'])->pluck('relative_id')->all();
});

it('offers a new brother the right father, and records him when ticked', function () {
    $this->actingAs($this->host)
        ->getJson(route('people.add.hints', ['relative_id' => $this->chris->id, 'relation' => 'sibling']))
        ->assertOk()->assertJsonCount(1)
        ->assertJsonFragment(['id' => $this->bill->id, 'relation' => 'parent', 'because' => 'Chris Millet’s parent', 'likely' => true]);

    $this->post(route('people.add.store'), [
        'first_name' => 'Jeff', 'last_name' => 'Millet', 'household' => 'none',
        'relative_id' => $this->chris->id, 'relation' => 'sibling',
        'also' => [['relative_id' => $this->bill->id, 'relation' => 'parent'], ['relative_id' => $this->youngBill->id, 'relation' => 'parent']],
    ])->assertSessionHasNoErrors();

    // The younger Bill was never offered, so asking for him does nothing.
    expect(($this->parentsOf)(Person::where('first_name', 'Jeff')->sole()))->toBe([$this->bill->id]);
});

it('links nothing extra when the offer is unticked, and then suggests it on the page', function () {
    $this->actingAs($this->host)->post(route('people.add.store'), [
        'first_name' => 'Jeff', 'household' => 'none', 'relative_id' => $this->chris->id, 'relation' => 'sibling',
    ])->assertSessionHasNoErrors();
    $jeff = Person::where('first_name', 'Jeff')->sole();

    expect(($this->parentsOf)($jeff))->toBe([]);
    $this->get(route('people.show', $jeff))
        ->assertInertia(fn ($page) => $page->has('hints', 1)->where('hints.0.id', $this->bill->id)->where('hints.0.relation', 'parent'));
    expect(collect(FamilyHints::for($this->bill))->pluck('relation', 'id')->all())->toBe([$jeff->id => 'child']);
});

it('reads a new child’s siblings and leaves a step-parent unticked', function () {
    $wife = Person::factory()->create();
    Family::link($this->bill->id, $wife->id, 'spouse');

    $hints = $this->actingAs($this->host)
        ->getJson(route('people.add.hints', ['relative_id' => $this->bill->id, 'relation' => 'child']))->json();

    expect(collect($hints)->mapWithKeys(fn ($h) => [$h['id'] => [$h['relation'], $h['likely']]])->all())
        ->toEqual([$this->chris->id => ['sibling', true], $wife->id => ['parent', false]]);
});

it('adds the rest from a person’s own page', function () {
    $jeff = Person::factory()->create();

    $this->actingAs($this->host)->post(route('people.relatives.store', $jeff), [
        'relative_id' => $this->chris->id, 'relation' => 'sibling',
        'also' => [['relative_id' => $this->bill->id, 'relation' => 'parent']],
    ])->assertSessionHasNoErrors();

    expect(($this->parentsOf)($jeff))->toBe([$this->bill->id])->and(FamilyHints::for($jeff))->toBe([]);
});

it('offers no third parent, and ticks none when there are too many', function () {
    [$jeff, $mom, $dad, $stepdad] = Person::factory()->count(4)->create();
    Family::link($this->chris->id, $mom->id, 'parent');
    Family::link($this->chris->id, $stepdad->id, 'parent');
    Family::link($jeff->id, $this->chris->id, 'sibling');

    expect(collect(FamilyHints::for($jeff)))->toHaveCount(3)->pluck('likely')->unique()->all()->toBe([false]);

    Family::link($jeff->id, $mom->id, 'parent');
    Family::link($jeff->id, $dad->id, 'parent');
    expect(collect(FamilyHints::for($jeff))->where('relation', 'parent'))->toBeEmpty();
});

it('stops suggesting a link once someone says it isn’t right', function () {
    $half = Person::factory()->create();
    Family::link($half->id, $this->chris->id, 'sibling');

    $this->actingAs($this->host)
        ->delete(route('people.hints.dismiss', $half), ['relative_id' => $this->bill->id, 'relation' => 'parent'])->assertRedirect();

    expect(FamilyHints::for($half))->toBe([])->and(FamilyHints::for($this->bill))->toBe([]);
});

it('keeps suggestions from people who can’t edit that family', function () {
    $jeff = Person::factory()->create();
    Family::link($jeff->id, $this->chris->id, 'sibling');
    $link = ['relative_id' => $this->bill->id, 'relation' => 'parent'];

    $this->actingAs(User::factory()->forPerson()->create());
    $this->get(route('people.show', $jeff))->assertInertia(fn ($page) => $page->has('hints', 0));
    $this->getJson(route('people.hints', [$jeff, ...$link]))->assertForbidden();
    $this->getJson(route('people.add.hints', $link))->assertForbidden();
    $this->delete(route('people.hints.dismiss', $jeff), $link)->assertForbidden();
});
