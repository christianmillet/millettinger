<?php

use App\Models\Chapter;
use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\Photo;
use App\Models\User;
use App\Support\GuestList;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Storage::fake('local'));

/** A past event hosted by a host, with the given people invited. */
function albumEvent(array $guests = []): Event
{
    $host = User::factory()->host()->forPerson()->create();
    $event = Event::factory()->past()->create(['host_id' => $host->id]);
    GuestList::set($event, ['people' => $guests]);

    return $event;
}

function albumPhoto(Event $event, array $attributes = [], array $people = []): Photo
{
    $photo = Photo::factory()->create(['event_id' => $event->id, ...$attributes]);
    Storage::disk('local')->put($photo->path, 'jpg');
    $photo->people()->syncWithPivotValues($people, ['tagged_by' => null]);

    return $photo;
}

it('opens the album on the invitation graphic until the host picks a cover from it', function () {
    $guest = User::factory()->forPerson()->create();
    $event = albumEvent([$guest->person_id]);
    $event->update(['cover_path' => 'covers/invite.jpg']);
    $photo = albumPhoto($event);

    $this->actingAs($guest)->get(route('events.album', $event))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Events/Album')
            ->where('event.cover_url', route('events.cover', $event))
            ->has('photos', 1));

    $this->actingAs($guest)->post(route('events.album.cover', $event), ['photo_id' => $photo->id])->assertForbidden();
    $this->actingAs($event->host)->post(route('events.album.cover', $event), ['photo_id' => $photo->id])->assertRedirect();

    expect($event->fresh()->card()['cover_url'])->toBe(route('photos.file', $photo));
});

it('lets the host tell the day in chapters, and uploaders pick one', function () {
    $guest = User::factory()->forPerson()->create();
    $event = albumEvent([$guest->person_id]);

    $this->actingAs($guest)->post(route('chapters.store', $event), ['title' => 'Dinner'])->assertForbidden();
    $this->actingAs($event->host)->post(route('chapters.store', $event), ['title' => 'Arrivals'])->assertRedirect();
    $this->actingAs($event->host)->post(route('chapters.store', $event), ['title' => 'The toast', 'story' => 'Grandpa’s toast ran eleven minutes.'])->assertRedirect();
    [$arrivals, $toast] = $event->chapters()->get();

    $this->actingAs($event->host)->post(route('chapters.move', [$event, $toast]), ['direction' => 'up']);
    expect($event->chapters()->pluck('title')->all())->toBe(['The toast', 'Arrivals']);

    $this->actingAs($guest)->post(route('photos.store'), [
        'event_id' => $event->id,
        'chapter_id' => $toast->id,
        'photos' => [UploadedFile::fake()->image('a.jpg')],
    ])->assertRedirect();
    $photo = Photo::sole();
    expect($photo->chapter_id)->toBe($toast->id);

    // A chapter from another event is refused.
    $other = Chapter::create(['event_id' => albumEvent()->id, 'title' => 'Elsewhere']);
    $this->actingAs($guest)->patch(route('photos.update', $photo), ['chapter_id' => $other->id])->assertNotFound();

    $this->actingAs($event->host)->patch(route('photos.update', $photo), ['chapter_id' => $arrivals->id])->assertRedirect();
    expect($photo->fresh()->chapter_id)->toBe($arrivals->id);

    $this->actingAs($guest)->post(route('comments.store'), ['on' => 'chapter', 'id' => $arrivals->id, 'body' => 'Look at us!'])->assertRedirect();
    $this->actingAs($event->host)->delete(route('chapters.destroy', [$event, $arrivals]))->assertRedirect();
    expect($photo->fresh()->chapter_id)->toBeNull();
});

it('shows hearts to everyone, with faces, and ranks the most loved', function () {
    $people = User::factory()->forPerson()->count(4)->create();
    $event = albumEvent($people->pluck('person_id')->all());
    $photos = collect(range(1, 4))->map(fn () => albumPhoto($event));

    $this->actingAs($people[0])->postJson(route('photos.heart', $photos[0]))->assertOk()
        ->assertJsonPath('hearts.count', 1)->assertJsonPath('hearts.mine', true);
    $this->travel(1)->minutes();
    $this->actingAs($people[1])->postJson(route('photos.heart', $photos[0]))->assertJsonPath('hearts.count', 2)
        ->assertJsonPath('hearts.faces.0.name', $people[1]->person->displayName());
    $this->actingAs($people[0])->postJson(route('photos.heart', $photos[0]))->assertJsonPath('hearts.count', 1)
        ->assertJsonPath('hearts.mine', false);
    $this->actingAs($people[2])->postJson(route('photos.heart', $photos[2]));
    $this->actingAs($people[2])->postJson(route('photos.heart', $photos[3]));

    $this->actingAs($people[3])->getJson(route('photos.details', $photos[0]))->assertOk()
        ->assertJsonPath('hearts.count', 1)->assertJsonPath('hearts.mine', false);

    $this->actingAs($people[3])->get(route('events.album', $event))
        ->assertInertia(fn (Assert $page) => $page->where('loved.0', $photos[0]->id)->has('loved', 3)
            ->where('life.hearts', 3));

    // Photos I loved, on My page.
    $this->actingAs($people[2])->get(route('people.show', $people[2]->person_id))
        ->assertInertia(fn (Assert $page) => $page->has('mine.loved', 2));

    $stranger = User::factory()->forPerson()->create();
    $this->actingAs($stranger)->postJson(route('photos.heart', $photos[0]))->assertForbidden();
});

it('takes replies one level deep, as JSON for the viewer', function () {
    $guest = User::factory()->forPerson()->create();
    $event = albumEvent([$guest->person_id]);
    $photo = albumPhoto($event);

    $first = $this->actingAs($guest)->postJson(route('comments.store'), ['on' => 'photo', 'id' => $photo->id, 'body' => 'Great one'])
        ->assertCreated()->json('comments.0.id');
    $reply = $this->actingAs($event->host)->postJson(route('comments.store'), ['on' => 'photo', 'id' => $photo->id, 'body' => 'Thanks', 'parent_id' => $first])
        ->assertJsonPath('comments.0.replies.0.body', 'Thanks')->json('comments.0.replies.0.id');
    $this->actingAs($guest)->postJson(route('comments.store'), ['on' => 'photo', 'id' => $photo->id, 'body' => 'Again', 'parent_id' => $reply])
        ->assertJsonPath('comments.0.replies.1.body', 'Again')
        ->assertJsonCount(1, 'comments');
});

it('lets someone in a photo hide it, and only they can bring it back', function () {
    $home = Household::factory()->create();
    $mom = User::factory()->forPerson(Person::factory()->in($home)->create(['birth_date' => '1980-01-01']))->create();
    $kid = Person::factory()->in($home)->create(['birth_date' => now()->subYears(8)]);
    $uploader = User::factory()->forPerson()->create();
    $cousin = User::factory()->forPerson()->create();
    $event = albumEvent([$mom->person_id, $kid->id, $uploader->person_id, $cousin->person_id]);
    $ofKid = albumPhoto($event, ['uploaded_by' => $uploader->id], [$kid->id]);
    $ofCousin = albumPhoto($event, ['uploaded_by' => $uploader->id], [$cousin->person_id]);
    $event->update(['cover_photo_id' => $ofKid->id]);

    // Not in it: no hiding. The uploader can't either.
    $this->actingAs($uploader)->post(route('photos.hide', $ofKid))->assertForbidden();
    $this->actingAs($cousin)->post(route('photos.hide', $ofKid))->assertForbidden();

    // A parent hides a photo of their child.
    $this->actingAs($mom)->postJson(route('photos.hide', $ofKid))->assertOk();
    expect($ofKid->fresh()->isHidden())->toBeTrue()
        ->and($event->fresh()->cover_photo_id)->toBeNull();

    // Gone for the cousin, everywhere; still there, marked, for the uploader and the host.
    $this->actingAs($cousin)->get(route('events.album', $event))
        ->assertInertia(fn (Assert $page) => $page->has('photos', 1)->where('photos.0.id', $ofCousin->id));
    $this->actingAs($cousin)->get(route('photos.file', $ofKid))->assertForbidden();
    $this->actingAs($uploader)->get(route('events.album', $event))
        ->assertInertia(fn (Assert $page) => $page->has('photos', 2)->where('photos.0.hidden', true)->where('life.photos', 1));
    $this->actingAs($event->host)->get(route('photos.file', $ofKid))->assertOk();
    $this->actingAs($uploader)->get(route('events.slideshow', $event))
        ->assertInertia(fn (Assert $page) => $page->where('slides', fn ($slides) => collect($slides)->where('id', $ofKid->id)->isEmpty()));

    // Nobody else can undo it, not even the host.
    $this->actingAs($event->host)->delete(route('photos.unhide', $ofKid))->assertForbidden();
    $this->actingAs($mom)->delete(route('photos.unhide', $ofKid))->assertRedirect();
    expect($ofKid->fresh()->isHidden())->toBeFalse();

    // The cousin hides their own.
    $this->actingAs($cousin)->post(route('photos.hide', $ofCousin))->assertRedirect();
    expect($ofCousin->fresh()->isHidden())->toBeTrue();
});

it('plays the album as a slideshow, chapter by chapter, or only the most loved', function () {
    $guest = User::factory()->forPerson()->create();
    $event = albumEvent([$guest->person_id]);
    $toast = Chapter::create(['event_id' => $event->id, 'title' => 'The toast', 'story' => 'Eleven minutes.', 'position' => 1]);
    $a = albumPhoto($event, ['chapter_id' => $toast->id]);
    $b = albumPhoto($event);
    $a->hearts()->attach($guest->id, ['created_at' => now()]);

    $this->actingAs($guest)->get(route('events.slideshow', $event))
        ->assertInertia(fn (Assert $page) => $page->component('Events/Slideshow')
            ->where('slides.0.type', 'title')
            ->where('slides.1.title', 'The toast')
            ->where('slides.2.id', $a->id)
            ->where('slides.3.id', $b->id));

    $this->actingAs($guest)->get(route('events.slideshow', [$event, 'loved' => 1]))
        ->assertInertia(fn (Assert $page) => $page->has('slides', 2)->where('slides.1.id', $a->id));
});

it('downloads one photo at a time, and sends a photo link to the album', function () {
    $guest = User::factory()->forPerson()->create();
    $event = albumEvent([$guest->person_id]);
    $photo = albumPhoto($event);

    $this->actingAs($guest)->get(route('photos.file', [$photo, 'download' => 1]))->assertOk()->assertDownload();
    $this->actingAs($guest)->get(route('photos.show', $photo))->assertRedirect(route('events.album', [$event, 'photo' => $photo->id]));
});
