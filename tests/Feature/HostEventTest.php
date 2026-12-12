<?php

use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('lets a host create an event with a cover and a guest list', function () {
    Storage::fake('local');
    $host = User::factory()->host()->create();
    $household = Household::factory()->create();
    Person::factory()->count(3)->in($household)->create();

    $this->actingAs($host)->post(route('events.store'), [
        'title' => 'Christmas Eve',
        'starts_at' => now()->addMonth()->format('Y-m-d H:i'),
        'status' => 'published',
        'cover' => UploadedFile::fake()->image('tree.jpg'),
        'guests' => ['households' => [$household->id]],
    ])->assertRedirect();

    $event = Event::sole();

    expect($event->host_id)->toBe($host->id)
        ->and($event->rsvps()->count())->toBe(3);
    Storage::disk('local')->assertExists($event->cover_path);
});

it('keeps members from creating events', function () {
    $this->actingAs(User::factory()->create())->get(route('events.create'))->assertForbidden();
});

it('keeps hosts out of other hosts’ events', function () {
    $event = Event::factory()->create();

    $this->actingAs(User::factory()->host()->create())->get(route('events.edit', $event))->assertForbidden();
});

it('serves the cover only to people who can see the event', function () {
    Storage::fake('local');
    $event = Event::factory()->create(['cover_path' => UploadedFile::fake()->image('c.jpg')->store('covers', 'local')]);

    $this->actingAs($event->host)->get(route('events.cover', $event))->assertOk();
    $this->actingAs(User::factory()->forPerson()->create())->get(route('events.cover', $event))->assertForbidden();
});
