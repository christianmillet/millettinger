<?php

use App\Mail\EventInvite;
use App\Models\Event;
use App\Models\Person;
use App\Models\Photo;
use App\Models\User;
use App\Support\GuestList;
use App\Support\StreamEmbed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

it('turns stream links into embeds or leaves them as join links', function (string $url, ?string $embed) {
    expect(StreamEmbed::for($url))->toBe($embed);
})->with([
    ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    ['https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    ['https://youtube.com/live/abcDEF12345', 'https://www.youtube-nocookie.com/embed/abcDEF12345'],
    ['https://vimeo.com/123456', 'https://player.vimeo.com/video/123456'],
    ['https://us02web.zoom.us/j/123', null],
]);

it('lets a guest add photos to the event album, and keeps others out', function () {
    Storage::fake('local');
    $guest = User::factory()->forPerson()->create();
    $event = Event::factory()->create();
    GuestList::set($event, ['people' => [$guest->person_id]]);

    $this->actingAs($guest)->post(route('photos.store'), [
        'event_id' => $event->id,
        'photos' => [UploadedFile::fake()->image('a.jpg', 1600, 1200), UploadedFile::fake()->image('b.jpg')],
        'people' => [$guest->person_id],
    ])->assertRedirect();

    $photo = Photo::first();
    expect(Photo::count())->toBe(2)
        ->and($photo->thumb_path)->not->toBeNull()
        ->and($photo->people()->count())->toBe(1);
    Storage::disk('local')->assertExists($photo->thumb_path);

    $stranger = User::factory()->forPerson()->create();
    $this->actingAs($stranger)->get(route('photos.show', $photo))->assertForbidden();
    $this->actingAs($stranger)->get(route('photos.file', $photo))->assertForbidden();
    $this->actingAs($guest)->get(route('photos.file', [$photo, 'thumb']))->assertOk();
});

it('takes short video clips into the album', function () {
    Storage::fake('local');
    $guest = User::factory()->forPerson()->create();
    $event = Event::factory()->create();
    GuestList::set($event, ['people' => [$guest->person_id]]);

    $this->actingAs($guest)->post(route('photos.store'), [
        'event_id' => $event->id,
        'photos' => [UploadedFile::fake()->create('clip.mp4', 2048, 'video/mp4')],
    ])->assertRedirect();

    expect(Photo::sole()->kind)->toBe('video');
});

it('lets guests comment on the event page', function () {
    $guest = User::factory()->forPerson()->create();
    $event = Event::factory()->create();
    GuestList::set($event, ['people' => [$guest->person_id]]);

    $this->actingAs($guest)->post(route('comments.store'), ['on' => 'event', 'id' => $event->id, 'body' => 'Wish I was there!'])->assertRedirect();
    expect($event->comments()->sole()->body)->toBe('Wish I was there!');

    $this->actingAs(User::factory()->forPerson()->create())
        ->post(route('comments.store'), ['on' => 'event', 'id' => $event->id, 'body' => 'Hi'])->assertForbidden();
});

it('emails invitations once, gives logins to people with email, and names those without', function () {
    Mail::fake();
    $event = Event::factory()->create();
    $withEmail = Person::factory()->create();
    $noEmail = Person::factory()->create(['email' => null]);
    GuestList::set($event, ['people' => [$withEmail->id, $noEmail->id]]);

    $this->actingAs($event->host)->post(route('events.invitations', $event))
        ->assertSessionHas('status', fn ($s) => str_contains($s, '1 invitation sent') && str_contains($s, $noEmail->displayName()));

    Mail::assertSent(EventInvite::class, 1);
    expect($withEmail->fresh()->user)->not->toBeNull();

    // A second press sends nothing new.
    $this->actingAs($event->host)->post(route('events.invitations', $event));
    Mail::assertSent(EventInvite::class, 1);
});

it('signs a guest in from their invitation link and opens the event page', function () {
    $guest = User::factory()->forPerson()->create();
    $event = Event::factory()->create();
    GuestList::set($event, ['people' => [$guest->person_id]]);

    $link = URL::temporarySignedRoute('invite.open', now()->addDay(), ['event' => $event, 'user' => $guest]);

    $this->get($link)->assertRedirect(route('events.show', $event));
    $this->assertAuthenticatedAs($guest);
});
