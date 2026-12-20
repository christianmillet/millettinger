<?php

use App\Models\Event;
use App\Models\Moment;
use App\Models\Person;
use App\Models\Pet;
use App\Models\Photo;
use App\Models\Tribe;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// Every page opens for the seeded family, as an admin and as a plain member.
beforeEach(function () {
    Storage::fake('local');
    $this->seed();
});

dataset('viewers', ['admin@example.test', 'member@example.test']);

it('opens every section', function (string $email) {
    $user = User::where('email', $email)->sole();
    $event = Event::first();
    $tribe = Tribe::whereNull('parent_id')->first();
    $photo = Photo::factory()->create(['event_id' => null, 'uploaded_by' => $user->id]);
    $moment = Moment::where('audience', 'everyone')->first();
    $pet = Pet::first();

    $pages = [
        [route('home'), 'Home'],
        [route('calendar'), 'Events/Index'],
        [route('calendar', ['month' => '2027-07']), 'Events/Index'],
        [route('events.show', $event), 'Events/Show'],
        [route('family'), 'Family/Index'],
        [route('family', ['q' => 'smi']), 'Family/Index'],
        [route('tribes'), 'Tribes/Index'],
        [route('tribes.show', $tribe), 'Tribes/Show'],
        [route('photos'), 'Photos/Index'],
        [route('photos', ['show' => 'family']), 'Photos/Index'],
        [route('photos.show', $photo), 'Photos/Show'],
        [route('memories'), 'Memories/Index'],
        [route('memories', ['show' => 'milestones']), 'Memories/Index'],
        [route('memories.create'), 'Memories/Create'],
        [route('memories.show', $moment), 'Memories/Show'],
        [route('pets.show', $pet), 'Pets/Show'],
        ...($user->canHost() ? [[route('review'), 'Memories/Review'], [route('memories.edit', $moment), 'Memories/Create']] : []),
        [route('people.show', $user->person_id), 'People/Show'],
        [route('people.tree', $user->person_id), 'People/Tree'],
        [route('people.edit', $user->person_id), 'People/Edit'],
        ...($user->canHost() ? [[route('people.add'), 'People/Add']] : []),
    ];

    foreach ($pages as [$url, $component]) {
        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
    }
})->with('viewers');

it('shows the experience on the home page', function () {
    $member = User::where('email', 'member@example.test')->sole();

    $this->actingAs($member)->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->component('Home')
        ->where('firstName', 'Lily')
        ->where('peopleAreCircle', true)
        ->has('featured.title')
        ->has('connections')
        ->has('tribes')
        ->where('counts.tribes', 4));
});

it('shows a person their tribes on their page', function () {
    $member = User::where('email', 'member@example.test')->sole();

    $this->actingAs($member)->get(route('people.show', $member->person_id))->assertInertia(fn (Assert $page) => $page
        ->has('tribes', 1)
        ->where('tribes.0.parent', 'The Smith tribe'));
});

it('marks an event happening now as live on the home page', function () {
    $member = User::where('email', 'member@example.test')->sole();
    $event = Event::first();
    $event->update(['starts_at' => now()->subMinutes(30), 'ends_at' => now()->addHours(2)]);

    $this->actingAs($member)->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->has('live', 1)
        ->where('live.0.id', $event->id));

    expect($event->fresh()->phase())->toBe('during');
});

it('lets a person edit their own page but not someone else’s', function () {
    $member = User::where('email', 'member@example.test')->sole();
    $other = Person::whereKeyNot($member->person_id)->first();

    $this->actingAs($member)->post(route('people.update', $member->person_id), ['first_name' => 'Lil', 'bio' => 'Hello!'])->assertRedirect();
    expect($member->person->fresh()->bio)->toBe('Hello!');

    $this->actingAs($member)->get(route('people.edit', $other))->assertForbidden();
});
