<?php

use App\Enums\RsvpStatus;
use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\Tribe;
use App\Models\User;
use App\Support\GuestList;

it('resolves people, households and tribes into one RSVP per person', function () {
    $household = Household::factory()->create();
    [$a, $b] = Person::factory()->count(2)->in($household)->create();
    $friend = Person::factory()->create();
    $tribe = Tribe::factory()->create();
    $tribe->members()->attach([$friend->id, $a->id]);
    $solo = Person::factory()->create();
    $event = Event::factory()->create();

    GuestList::set($event, ['households' => [$household->id], 'tribes' => [$tribe->id], 'people' => [$solo->id]]);

    expect($event->rsvps()->pluck('person_id')->sort()->values()->all())
        ->toBe(collect([$a->id, $b->id, $friend->id, $solo->id])->sort()->values()->all());
});

it('keeps answers already given and drops people taken off the list', function () {
    [$stays, $goes] = Person::factory()->count(2)->create();
    $event = Event::factory()->create();
    GuestList::set($event, ['people' => [$stays->id, $goes->id]]);
    $event->rsvps()->where('person_id', $stays->id)->update(['status' => RsvpStatus::Yes]);

    GuestList::set($event, ['people' => [$stays->id]]);

    expect($event->rsvps()->count())->toBe(1)
        ->and($event->rsvps()->first()->status)->toBe(RsvpStatus::Yes);
});

it('shows an event only to its guests, its host and admins', function () {
    $guest = User::factory()->forPerson()->create();
    $outsider = User::factory()->forPerson()->create();
    $event = Event::factory()->create();
    GuestList::set($event, ['people' => [$guest->person_id]]);

    $this->actingAs($guest)->get(route('events.show', $event))->assertOk();
    $this->actingAs($outsider)->get(route('events.show', $event))->assertForbidden();
    $this->actingAs($event->host)->get(route('events.show', $event))->assertOk();
    $this->actingAs(User::factory()->admin()->create())->get(route('events.show', $event))->assertOk();
});

it('hides drafts from guests', function () {
    $guest = User::factory()->forPerson()->create();
    $event = Event::factory()->draft()->create();
    GuestList::set($event, ['people' => [$guest->person_id]]);

    $this->actingAs($guest)->get(route('events.show', $event))->assertForbidden();
    $this->actingAs($guest)->get(route('calendar'))
        ->assertInertia(fn ($page) => $page->component('Events/Index')->where('featured', null)->has('upcoming', 0));
});

it('lists the events a person is invited to on their calendar', function () {
    $guest = User::factory()->forPerson()->create();
    $mine = Event::factory()->create(['title' => 'Christmas Eve', 'starts_at' => now()->addWeek()]);
    $later = Event::factory()->create(['title' => 'Fourth of July', 'starts_at' => now()->addMonths(6)]);
    Event::factory()->create(['title' => 'Not mine']);
    GuestList::set($mine, ['people' => [$guest->person_id]]);
    GuestList::set($later, ['people' => [$guest->person_id]]);

    // The next one is the big featured event; the rest follow as cards.
    $this->actingAs($guest)->get(route('calendar'))
        ->assertInertia(fn ($page) => $page->where('featured.title', 'Christmas Eve')->where('featured.my_status', 'pending')
            ->has('upcoming', 1)->where('upcoming.0.title', 'Fourth of July'));
});
