<?php

use App\Enums\Audience;
use App\Enums\MomentKind;
use App\Enums\Role;
use App\Enums\Screening;
use App\Models\Event;
use App\Models\Household;
use App\Models\Moment;
use App\Models\Person;
use App\Models\Pet;
use App\Models\Photo;
use App\Models\Tribe;
use App\Models\User;
use App\Services\PhotoFilter\HoldForReview;
use App\Services\PhotoFilter\PhotoFilter;
use App\Services\PhotoFilter\Sightengine;
use App\Support\GuestList;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Storage::fake('local'));

/** A grown-up with a login, in a household. */
function adultIn(Household $household, array $extra = []): User
{
    return User::factory()->forPerson(Person::factory()->in($household)->create(['birth_date' => '1980-01-01', ...$extra]))->create();
}

it('posts a moment with photos and shows it to the people in it and their households', function () {
    $home = Household::factory()->create();
    $poster = adultIn($home);
    $wife = Person::factory()->in($home)->create();
    $kidsHome = Household::factory()->create();
    $son = Person::factory()->in($kidsHome)->create();
    $sonsWife = adultIn($kidsHome);
    $stranger = User::factory()->forPerson()->create();

    $this->actingAs($poster)->post(route('memories.store'), [
        'title' => 'Opening night', 'kind' => 'performance', 'happened_on' => now()->subDay()->toDateString(),
        'place' => 'Zach Theatre', 'audience' => 'people',
        'about' => [$wife->id], 'there' => [$son->id],
        'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
    ])->assertRedirect();

    $moment = Moment::sole();
    expect($moment->photos()->count())->toBe(2)
        ->and($moment->place->name)->toBe('Zach Theatre')
        ->and($moment->people()->wherePivot('role', 'about')->pluck('people.id')->all())->toBe([$wife->id])
        ->and(Photo::first()->people()->count())->toBe(2);

    $this->actingAs($sonsWife)->get(route('memories.show', $moment))->assertOk();
    $this->actingAs($sonsWife)->get(route('photos.file', Photo::first()))->assertOk();
    $this->actingAs($stranger)->get(route('memories.show', $moment))->assertForbidden();
    $this->actingAs($stranger)->get(route('photos.file', Photo::first()))->assertForbidden();
    $this->actingAs($stranger)->get(route('memories'))->assertInertia(fn (Assert $p) => $p->has('items', 0));
});

it('shares with tribes and the tribes inside them', function () {
    $top = Tribe::factory()->create();
    $florida = Tribe::factory()->create(['parent_id' => $top->id]);
    $other = Tribe::factory()->create();
    $poster = User::factory()->forPerson()->create();
    $cousin = User::factory()->forPerson()->create();
    $outsider = User::factory()->forPerson()->create();
    $florida->members()->attach($cousin->person_id);
    $other->members()->attach($outsider->person_id);

    $moment = Moment::factory()->create(['audience' => Audience::Tribes, 'posted_by' => $poster->id]);
    $moment->tribes()->attach($top);

    expect(Moment::query()->visibleTo($cousin)->count())->toBe(1)
        ->and(Moment::query()->visibleTo($outsider)->count())->toBe(0)
        ->and(Moment::query()->visibleTo($poster)->count())->toBe(1);
});

it('keeps "just me" moments to the poster and puts event moments behind the guest list', function () {
    $poster = User::factory()->forPerson()->create();
    $guest = User::factory()->forPerson()->create();
    $other = User::factory()->forPerson()->create();
    $tagged = Moment::factory()->create(['audience' => Audience::JustMe, 'posted_by' => $poster->id]);
    $tagged->people()->attach($other->person_id, ['role' => 'about']);
    $everyone = Moment::factory()->create(['audience' => Audience::Everyone, 'posted_by' => $poster->id]);

    $event = Event::factory()->create(['host_id' => $poster->id]);
    GuestList::set($event, ['people' => [$guest->person_id]]);
    $inEvent = Moment::factory()->create(['audience' => Audience::Event, 'event_id' => $event->id, 'posted_by' => $poster->id]);

    expect(Moment::query()->visibleTo($other)->pluck('id')->all())->toBe([$everyone->id])
        ->and(Moment::query()->visibleTo($guest)->pluck('id')->sort()->values()->all())->toBe([$everyone->id, $inEvent->id]);
});

it('lets only the owner post a milestone', function () {
    $home = Household::factory()->create();
    $nephew = adultIn($home);
    $uncle = adultIn(Household::factory()->create());
    $engagement = fn (array $owner) => [
        'title' => 'Engaged!', 'kind' => 'engagement', 'happened_on' => now()->toDateString(), 'audience' => 'everyone',
        'about' => [$nephew->person_id], ...$owner,
    ];

    // The uncle can't break the nephew's news, as the nephew or as his household.
    $this->actingAs($uncle)->post(route('memories.store'), $engagement(['owner_type' => 'person', 'owner_id' => $nephew->person_id]))
        ->assertSessionHasErrors('owner_type');
    $this->actingAs($uncle)->post(route('memories.store'), $engagement(['owner_type' => 'household', 'owner_id' => $home->id]))
        ->assertSessionHasErrors('owner_type');
    $this->actingAs($uncle)->post(route('memories.store'), $engagement([]))->assertSessionHasErrors('owner_type');
    expect(Moment::count())->toBe(0);

    $this->actingAs($nephew)->post(route('memories.store'), $engagement(['owner_type' => 'person', 'owner_id' => $nephew->person_id]))
        ->assertSessionHasNoErrors();
    $moment = Moment::sole();
    expect($moment->owner->is($nephew->person))->toBeTrue()
        ->and($moment->kind)->toBe(MomentKind::Engagement);
});

it('lets an adult post for the household, a steward for the tribe and the host for the event', function () {
    $home = Household::factory()->create();
    $mom = adultIn($home);
    $mom->update(['role' => Role::Host]);
    $teen = adultIn($home, ['birth_date' => now()->subYears(15)->toDateString()]);
    $tribe = Tribe::factory()->create();
    $tribe->members()->attach([$mom->person_id => ['is_steward' => true], $teen->person_id => ['is_steward' => false]]);
    $event = Event::factory()->create(['host_id' => $mom->id]);
    $base = ['title' => 'News', 'happened_on' => now()->toDateString(), 'audience' => 'people'];

    $this->actingAs($mom)->post(route('memories.store'), [...$base, 'kind' => 'new_pet', 'owner_type' => 'household', 'owner_id' => $home->id])->assertSessionHasNoErrors();
    $this->actingAs($mom)->post(route('memories.store'), [...$base, 'kind' => 'tradition', 'audience' => 'tribes', 'tribes' => [$tribe->id], 'owner_type' => 'tribe', 'owner_id' => $tribe->id])->assertSessionHasNoErrors();
    $this->actingAs($mom)->post(route('memories.store'), [...$base, 'kind' => 'wedding', 'owner_type' => 'event', 'owner_id' => $event->id])->assertSessionHasNoErrors();

    $this->actingAs($teen)->post(route('memories.store'), [...$base, 'kind' => 'new_pet', 'owner_type' => 'household', 'owner_id' => $home->id])->assertSessionHasErrors('owner_type');
    $this->actingAs($teen)->post(route('memories.store'), [...$base, 'kind' => 'tradition', 'owner_type' => 'tribe', 'owner_id' => $tribe->id])->assertSessionHasErrors('owner_type');

    expect(Moment::count())->toBe(3)
        ->and(Moment::where('kind', 'wedding')->sole()->event_id)->toBe($event->id)
        ->and(Moment::where('kind', 'wedding')->sole()->audience)->toBe(Audience::Event);
});

it('holds flagged uploads until a host releases them', function () {
    app()->instance(PhotoFilter::class, new HoldForReview);
    $poster = User::factory()->forPerson()->create();
    $host = User::factory()->host()->forPerson()->create();
    $member = User::factory()->forPerson()->create();

    $this->actingAs($poster)->post(route('memories.store'), [
        'title' => 'Beach day', 'kind' => 'trip', 'happened_on' => now()->toDateString(), 'audience' => 'everyone',
        'photos' => [UploadedFile::fake()->image('beach.jpg')],
    ])->assertSessionHas('status', fn ($s) => str_contains($s, 'held for a host'));

    $photo = Photo::sole();
    expect($photo->screening)->toBe(Screening::Held);
    $this->actingAs($member)->get(route('photos.file', $photo))->assertForbidden();
    $this->actingAs($poster)->get(route('photos.file', $photo))->assertForbidden();
    $this->actingAs($member)->get(route('memories.show', Moment::sole()))->assertInertia(fn (Assert $p) => $p->has('moment.photos', 0));

    $this->actingAs($member)->get(route('review'))->assertForbidden();
    $this->actingAs($member)->post(route('review.release', $photo))->assertForbidden();
    $this->actingAs($host)->get(route('review'))->assertInertia(fn (Assert $p) => $p->has('photos', 1));
    $this->actingAs($host)->get(route('photos.file', $photo))->assertOk();
    $this->actingAs($host)->post(route('review.release', $photo))->assertRedirect();

    expect($photo->fresh()->screening)->toBe(Screening::Released);
    $this->actingAs($member)->get(route('photos.file', $photo))->assertOk();
});

it('asks the image service and holds what it flags', function () {
    Http::fake([
        'api.sightengine.com/*' => Http::sequence()
            ->push(['status' => 'success', 'nudity' => ['sexual_activity' => 0.01, 'sexual_display' => 0.02, 'erotica' => 0.03, 'suggestive' => 0.9]])
            ->push(['status' => 'success', 'nudity' => ['sexual_activity' => 0.01, 'sexual_display' => 0.91, 'erotica' => 0.2]])
            ->push(['status' => 'failure', 'error' => ['message' => 'nope']], 500),
    ]);
    $filter = new Sightengine('u', 's', 0.5);
    $upload = UploadedFile::fake()->image('x.jpg');
    $file = $upload->getRealPath();

    expect($filter->check($file, 'image/jpeg')->held)->toBeFalse()
        ->and($filter->check($file, 'image/jpeg')->held)->toBeTrue()
        ->and($filter->check($file, 'image/jpeg')->held)->toBeTrue();
});

it('lets the people in a moment add theirs and take themselves out', function () {
    $poster = User::factory()->forPerson()->create();
    $friend = User::factory()->forPerson()->create();
    $moment = Moment::factory()->create(['posted_by' => $poster->id]);
    $moment->people()->attach($friend->person_id, ['role' => 'there']);

    $this->actingAs($friend)->post(route('memories.photos', $moment), ['photos' => [UploadedFile::fake()->image('mine.jpg')]])->assertRedirect();
    expect($moment->photos()->count())->toBe(1);

    $this->actingAs($friend)->delete(route('memories.untag', [$moment, $friend->person_id]))->assertRedirect();
    expect($moment->people()->count())->toBe(0);
    // Out of it now, and the audience was the people in it, so it's gone from view.
    $this->actingAs($friend)->get(route('memories.show', $moment))->assertForbidden();
    $this->actingAs($poster)->delete(route('memories.untag', [$moment, $poster->person_id]))->assertRedirect();
});

it('only lets the poster edit or remove a moment', function () {
    $poster = User::factory()->forPerson()->create();
    $other = User::factory()->forPerson()->create();
    $moment = Moment::factory()->create(['posted_by' => $poster->id, 'audience' => Audience::Everyone]);

    $this->actingAs($other)->get(route('memories.edit', $moment))->assertForbidden();
    $this->actingAs($other)->delete(route('memories.destroy', $moment))->assertForbidden();
    $this->actingAs($poster)->post(route('memories.update', $moment), [
        'title' => 'Renamed', 'kind' => 'everyday', 'happened_on' => '1987-06-01', 'date_precision' => 'about', 'audience' => 'everyone',
    ])->assertSessionHasNoErrors();
    expect($moment->fresh()->when())->toBe('about 1987');
    $this->actingAs($poster)->delete(route('memories.destroy', $moment))->assertRedirect(route('memories'));
    expect(Moment::count())->toBe(0);
});

it('builds a person’s story from their moments and the events they went to', function () {
    $viewer = User::factory()->admin()->forPerson()->create();
    $nephew = Person::factory()->create();
    $moment = Moment::factory()->create(['audience' => Audience::Everyone, 'happened_on' => now()->subDays(3)->toDateString()]);
    $moment->people()->attach($nephew, ['role' => 'about']);
    $party = Event::factory()->create(['starts_at' => now()->subMonth(), 'status' => 'published']);
    GuestList::set($party, ['people' => [$nephew->id]]);
    $party->rsvps()->update(['status' => 'yes']);

    $this->actingAs($viewer)->get(route('people.show', $nephew))->assertInertia(fn (Assert $p) => $p
        ->has('story', 2)
        ->where('story.0.type', 'moment')
        ->where('story.1.type', 'event'));
});

it('gives pets a page and a story, off the tree', function () {
    $home = Household::factory()->create();
    $owner = adultIn($home);
    $neighbor = User::factory()->forPerson()->create();

    $this->actingAs($owner)->post(route('pets.store'), ['name' => 'Biscuit', 'species' => 'dog'])->assertRedirect();
    $pet = Pet::sole();
    expect($pet->household_id)->toBe($home->id);

    $moment = Moment::factory()->create(['posted_by' => $neighbor->id, 'audience' => Audience::People]);
    $moment->pets()->attach($pet);

    // The pet's household sees moments the pet is in.
    $this->actingAs($owner)->get(route('pets.show', $pet))->assertInertia(fn (Assert $p) => $p
        ->component('Pets/Show')->has('story', 1)->where('canEdit', true));
    $this->actingAs($neighbor)->post(route('pets.update', $pet), ['name' => 'Nope'])->assertForbidden();
    $this->actingAs($owner)->get(route('people.show', $owner->person_id))->assertInertia(fn (Assert $p) => $p->has('pets', 1)->where('canAddPet', true));
});

it('wraps loose photos in a moment so they get an audience', function () {
    $poster = User::factory()->forPerson()->create();
    $stranger = User::factory()->forPerson()->create();

    $this->actingAs($poster)->post(route('photos.store'), ['photos' => [UploadedFile::fake()->image('a.jpg')], 'caption' => 'Lunch'])->assertRedirect();

    $photo = Photo::sole();
    expect($photo->moment->title)->toBe('Lunch')
        ->and($photo->moment->audience)->toBe(Audience::People);
    $this->actingAs($stranger)->get(route('photos.file', $photo))->assertForbidden();
});

it('shows this week’s moments on the home page', function () {
    $viewer = User::factory()->forPerson()->create();
    Moment::factory()->create(['audience' => Audience::Everyone, 'title' => 'Biscuit comes home']);
    Moment::factory()->create(['audience' => Audience::Everyone, 'created_at' => now()->subDays(20)]);

    $this->actingAs($viewer)->get(route('home'))->assertInertia(fn (Assert $p) => $p
        ->has('thisWeek', 1)->where('thisWeek.0.title', 'Biscuit comes home'));
});

it('lets people comment on a moment they can see', function () {
    $viewer = User::factory()->forPerson()->create();
    $moment = Moment::factory()->create(['audience' => Audience::Everyone]);
    $hidden = Moment::factory()->create(['audience' => Audience::JustMe, 'posted_by' => User::factory()->create()->id]);

    $this->actingAs($viewer)->post(route('comments.store'), ['on' => 'moment', 'id' => $moment->id, 'body' => 'Congrats!'])->assertRedirect();
    $this->actingAs($viewer)->post(route('comments.store'), ['on' => 'moment', 'id' => $hidden->id, 'body' => 'Hi'])->assertForbidden();
    expect($moment->comments()->sole()->body)->toBe('Congrats!');
});
