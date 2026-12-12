<?php

use App\Enums\RsvpStatus;
use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\User;
use App\Support\GuestList;

beforeEach(function () {
    $this->household = Household::factory()->create();
    $this->me = User::factory()->forPerson(Person::factory()->in($this->household)->create())->create();
    $this->spouse = Person::factory()->in($this->household)->create();
    $this->event = Event::factory()->create();
    GuestList::set($this->event, ['households' => [$this->household->id]]);
});

it('lets one person answer for their whole household, counted per person', function () {
    $this->actingAs($this->me)->put(route('events.rsvp', $this->event), ['answers' => [
        ['person_id' => $this->me->person_id, 'status' => 'yes'],
        ['person_id' => $this->spouse->id, 'status' => 'no'],
    ]])->assertSessionHasNoErrors();

    $rsvp = $this->event->rsvps()->where('person_id', $this->spouse->id)->first();

    expect($rsvp->status)->toBe(RsvpStatus::No)
        ->and($rsvp->responded_by)->toBe($this->me->person_id)
        ->and(GuestList::counts($this->event))->toMatchArray(['yes' => 1, 'no' => 1, 'pending' => 0]);
});

it('refuses an answer for someone outside the household', function () {
    $other = Person::factory()->create();
    GuestList::set($this->event, ['households' => [$this->household->id], 'people' => [$other->id]]);

    $this->actingAs($this->me)->put(route('events.rsvp', $this->event), ['answers' => [
        ['person_id' => $other->id, 'status' => 'yes'],
    ]])->assertForbidden();
});

it('refuses RSVPs from people who are not invited', function () {
    $outsider = User::factory()->forPerson()->create();

    $this->actingAs($outsider)->put(route('events.rsvp', $this->event), ['answers' => [
        ['person_id' => $outsider->person_id, 'status' => 'yes'],
    ]])->assertForbidden();
});

it('closes RSVPs after the deadline', function () {
    $this->event->update(['rsvp_deadline' => now()->subDay()]);

    $this->actingAs($this->me)->put(route('events.rsvp', $this->event), ['answers' => [
        ['person_id' => $this->me->person_id, 'status' => 'yes'],
    ]])->assertForbidden();
});

it('shows the household on the event page, the viewer first', function () {
    $this->actingAs($this->me)->get(route('events.show', $this->event))
        ->assertInertia(fn ($page) => $page->has('household', 2)->where('household.0.person_id', $this->me->person_id)->where('canRsvp', true));
});
