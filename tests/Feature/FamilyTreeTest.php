<?php

use App\Models\Person;
use App\Models\Relationship;
use App\Models\User;
use App\Support\Family;
use App\Support\FamilyTree;

it('stores every family link in both directions', function () {
    [$child, $parent] = Person::factory()->count(2)->create();

    expect(Family::link($child->id, $parent->id, 'parent'))->toBeTrue()
        ->and(Family::link($child->id, $parent->id, 'parent'))->toBeFalse();

    expect(Relationship::where(['person_id' => $parent->id, 'relative_id' => $child->id, 'relation' => 'child'])->exists())->toBeTrue();

    Family::unlink($parent->id, $child->id, 'child');
    expect(Relationship::count())->toBe(0);
});

it('builds a three-generation graph with relations named from the root', function () {
    [$grandpa, $grandma, $dad, $mom, $me, $sister, $aunt, $cousin] = Person::factory()->count(8)->create();
    Family::link($grandpa->id, $grandma->id, 'spouse');
    Family::link($dad->id, $grandpa->id, 'parent');
    Family::link($aunt->id, $grandpa->id, 'parent');
    Family::link($dad->id, $mom->id, 'spouse');
    Family::link($me->id, $dad->id, 'parent');
    Family::link($me->id, $mom->id, 'parent');
    Family::link($me->id, $sister->id, 'sibling');
    Family::link($cousin->id, $aunt->id, 'parent');
    $viewer = User::factory()->forPerson($me)->create();

    $graph = FamilyTree::build($me, $viewer);
    $byId = collect($graph['people'])->keyBy('id');

    expect($graph['root'])->toBe($me->id)
        ->and($byId[$me->id]['relation_label'])->toBe('You')
        ->and($byId[$grandpa->id]['generation'])->toBe(-2)
        ->and($byId[$grandpa->id]['relation_label'])->toBe('Grandparent')
        ->and($byId[$aunt->id]['relation_label'])->toBe('Aunt/Uncle')
        ->and($byId[$sister->id]['relation_label'])->toBe('Sibling')
        ->and($byId[$cousin->id]['generation'])->toBe(0)
        ->and(collect($graph['couples'])->pluck('a')->all())->toContain(min($dad->id, $mom->id))
        ->and(collect($graph['parents'])->where('child', $me->id)->pluck('parent')->sort()->values()->all())
        ->toBe(collect([$dad->id, $mom->id])->sort()->values()->all());
});

it('renders the tree page', function () {
    $me = User::factory()->forPerson()->create();

    $this->actingAs($me)->get(route('people.tree', $me->person_id))
        ->assertInertia(fn ($page) => $page->component('People/Tree')->where('graph.root', $me->person_id));
});

it('lets people add family to their own page but not to a stranger’s', function () {
    $me = User::factory()->forPerson()->create();
    [$mom, $stranger] = Person::factory()->count(2)->create();

    $this->actingAs($me)->post(route('people.relatives.store', $me->person_id), ['relative_id' => $mom->id, 'relation' => 'parent'])
        ->assertSessionHasNoErrors();
    expect(Relationship::where(['person_id' => $mom->id, 'relation' => 'child'])->exists())->toBeTrue();

    $this->actingAs($me)->post(route('people.relatives.store', $stranger->id), ['relative_id' => $mom->id, 'relation' => 'sibling'])
        ->assertForbidden();
});
