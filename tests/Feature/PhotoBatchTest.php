<?php

use App\Enums\Screening;
use App\Models\Event;
use App\Models\Photo;
use App\Models\PhotoBatch;
use App\Models\User;
use App\Services\PhotoEye\ClaudeEye;
use App\Services\PhotoEye\PhotoEye;
use App\Services\PhotoFilter\HoldForReview;
use App\Services\PhotoFilter\PhotoFilter;
use App\Support\GuestList;
use App\Support\PhotoSense;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Storage::fake('local'));

/** A picture full of detail; the same seed gives the same picture, soft turns it to mush. */
function snap(string $name, int $seed, bool $soft = false): UploadedFile
{
    $image = imagecreatetruecolor(640, 480);
    mt_srand($seed);
    for ($i = 0; $i < 400; $i++) {
        imagefilledrectangle($image, $x = mt_rand(0, 620), $y = mt_rand(0, 460), $x + mt_rand(8, 90), $y + mt_rand(8, 90),
            imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
    }
    if ($soft) {
        $image = imagescale(imagescale($image, 10, 8), 640, 480, IMG_BICUBIC);
    }
    $path = tempnam(sys_get_temp_dir(), 'snap');
    imagejpeg($image, $path, 90);

    return new UploadedFile($path, $name, 'image/jpeg', test: true);
}

/** @return array{Event, User} A past event and a guest who was there. */
function partyWithGuest(): array
{
    $guest = User::factory()->forPerson()->create();
    $event = Event::factory()->past()->create(['host_id' => User::factory()->host()->forPerson()->create()->id]);
    GuestList::set($event, ['people' => [$guest->person_id]]);

    return [$event, $guest];
}

function startBatch(User $user, Event $event, array $files): PhotoBatch
{
    $batch = PhotoBatch::findOrFail(test()->actingAs($user)->postJson(route('batches.store', $event))->assertCreated()->json('id'));
    foreach ($files as $file) {
        test()->actingAs($user)->postJson(route('batches.add', $batch), ['photo' => $file])->assertCreated();
    }

    return $batch;
}

function lookOver(User $user, PhotoBatch $batch): array
{
    $looks = test()->actingAs($user)->postJson(route('batches.sort', $batch))->assertOk()->json('looks');
    foreach ($looks as $ids) {
        test()->actingAs($user)->postJson(route('batches.look', $batch), ['photos' => $ids])->assertOk();
    }
    test()->actingAs($user)->postJson(route('batches.arrange', $batch))->assertOk();

    return $looks;
}

/** Claude, answering with these in turn. Requests are recorded in $sent. */
function claudeAnswers(array $answers, array &$sent = []): void
{
    $stack = HandlerStack::create(new MockHandler(array_map(fn ($a) => is_array($a)
        ? new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => $a['stop'] ?? 'end_turn', 'stop_sequence' => null,
            'content' => [['type' => 'text', 'text' => json_encode($a)]], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ])) : $a, $answers)));
    $stack->push(Middleware::history($sent));
    app()->instance(PhotoEye::class, new ClaudeEye('test-key', 'claude-opus-5-6', new Client(['handler' => $stack, 'http_errors' => false])));
}

it('keeps the best of a burst and sets aside the blurry one, without Claude', function () {
    [$event, $guest] = partyWithGuest();
    $batch = startBatch($guest, $event, [
        snap('20261224-120000.jpg', 1), snap('20261224-120001.jpg', 1), snap('20261224-120002.jpg', 1),
        snap('20261224-121000.jpg', 2), snap('20261224-122000.jpg', 3, soft: true),
    ]);

    expect(lookOver($guest, $batch))->toHaveCount(1);

    $picks = Photo::query()->orderBy('taken_at')->get()->map(fn (Photo $p) => $p->look['pick'] !== 'out');
    expect($picks->take(3)->filter())->toHaveCount(1)
        ->and($picks[3])->toBeTrue()
        ->and($picks[4])->toBeFalse();
    $this->get(route('batches.show', $batch))->assertInertia(fn (Assert $page) => $page->component('Events/Curate')
        ->has('photos', 5)->where('batch.status', 'ready')->where('batch.claude', false)->where('batch.by_hand', true));
});

it('keeps a batch to its uploader until they add it, and what they leave out after that', function () {
    [$event, $guest] = partyWithGuest();
    $batch = startBatch($guest, $event, [snap('20261224-120000.jpg', 1), snap('20261224-121000.jpg', 2)]);
    [$in, $out] = Photo::query()->orderBy('id')->get()->all();
    lookOver($guest, $batch);

    foreach ([$event->host, User::factory()->admin()->create()] as $other) {
        $this->actingAs($other)->get(route('batches.show', $batch))->assertForbidden();
        $this->actingAs($other)->get(route('photos.file', $in))->assertForbidden();
        $this->actingAs($other)->get(route('events.album', $event))->assertInertia(fn (Assert $page) => $page->has('photos', 0)->has('waiting', 0));
        $this->actingAs($other)->delete(route('photos.destroy', $in))->assertForbidden();
    }
    $this->actingAs($guest)->get(route('photos.file', $in))->assertOk();

    $this->actingAs($guest)->put(route('batches.publish', $batch), [
        'photos' => [['id' => $in->id, 'pick' => 'highlight', 'moment' => 'n0'], ['id' => $out->id, 'pick' => 'out', 'moment' => 'n0']],
        'moments' => [['key' => 'n0', 'title' => 'Dinner'], ['key' => 'n1', 'title' => 'Nobody came']],
    ])->assertRedirect(route('events.album', $event));

    expect($event->chapters()->pluck('title')->all())->toBe(['Dinner'])
        ->and($in->fresh())->highlight->toBeTrue()->screening->toBe(Screening::Clear)
        ->and($in->fresh()->chapter->title)->toBe('Dinner')
        ->and($out->fresh()->screening)->toBe(Screening::Draft);
    $this->actingAs($event->host)->get(route('events.album', $event))->assertInertia(fn (Assert $page) => $page->has('photos', 1)->where('photos.0.lead', true));
    $this->actingAs($guest)->get(route('events.album', $event))->assertInertia(fn (Assert $page) => $page->where('waiting.0.count', 1)->where('waiting.0.done', true));

    $this->actingAs($guest)->delete(route('batches.destroy', $batch))->assertRedirect();
    expect(Photo::query()->pluck('id')->all())->toBe([$in->id]);
});

it('still holds a guest’s photos for a host when no filter is connected, but not a host’s own', function () {
    app()->instance(PhotoFilter::class, new HoldForReview);
    [$event, $guest] = partyWithGuest();

    foreach ([[$guest, Screening::Held], [$event->host, Screening::Released]] as [$user, $expected]) {
        $batch = startBatch($user, $event, [snap('20261224-120000.jpg', 1)]);
        $photo = Photo::query()->latest('id')->first();
        lookOver($user, $batch);
        $this->actingAs($user)->put(route('batches.publish', $batch), ['photos' => [['id' => $photo->id, 'pick' => 'album']]])->assertRedirect();
        expect($photo->fresh()->screening)->toBe($expected);
    }
});

it('follows what Claude says about repeats, private photos and moments', function () {
    [$event, $guest] = partyWithGuest();
    $batch = startBatch($guest, $event, [snap('20261224-120000.jpg', 1), snap('20261224-120001.jpg', 1), snap('20261224-120500.jpg', 2), snap('20261224-121000.jpg', 3)]);
    [$a, $b, $card, $cake] = Photo::query()->orderBy('id')->pluck('id')->all();
    $look = fn (int $id, array $more = []) => ['photo' => $id, 'keep' => true, 'better' => null, 'score' => 7, 'issues' => [], 'about' => 'Cake', 'spotlight' => false, ...$more];
    $sent = [];
    claudeAnswers([
        ['photos' => [$look($a, ['better' => $b, 'issues' => ['eyes_closed']]), $look($b), $look($card, ['issues' => ['private']]), $look($cake, ['score' => 99]), $look(9999)]],
        ['moments' => [['existing' => null, 'title' => 'Cake', 'photos' => [$b, $cake, 9999]], ['existing' => 777, 'title' => '', 'photos' => [$cake]]], 'highlights' => [$cake, $a]],
    ], $sent);

    lookOver($guest, $batch);

    expect(Photo::query()->orderBy('id')->get()->map(fn (Photo $p) => $p->look['pick'])->all())->toBe(['out', 'album', 'out', 'highlight'])
        ->and(Photo::find($a)->look['better'])->toBe($b)
        ->and(Photo::find($cake)->score)->toBe(10)
        ->and($batch->fresh())->by_hand->toBeFalse()->moments->toBe([['key' => 'n0', 'title' => 'Cake', 'chapter_id' => null]]);

    $body = json_decode((string) $sent[0]['request']->getBody(), true);
    expect($body['messages'][0]['content'][1]['source'])->toMatchArray(['type' => 'base64', 'media_type' => 'image/jpeg'])
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['fallbacks'])->toBe('default')
        ->and($sent[0]['request']->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01');
});

it('carries on by itself when Claude fails', function () {
    [$event, $guest] = partyWithGuest();
    $batch = startBatch($guest, $event, [snap('20261224-120000.jpg', 1)]);
    claudeAnswers([['stop' => 'refusal'], new Response(401, [], '{}')]);

    lookOver($guest, $batch);

    expect(Photo::sole()->look['pick'])->toBe('highlight')->and($batch->fresh()->by_hand)->toBeTrue();
});

it('lets the host pick highlights for an album that is already up, without taking anything out', function () {
    [$event, $guest] = partyWithGuest();
    $dinner = $event->chapters()->create(['title' => 'Dinner', 'position' => 1]);
    foreach ([1, 1, 2] as $i => $seed) {
        Storage::disk('local')->put("p{$i}.jpg", snap('x.jpg', $seed)->getContent());
        Photo::factory()->create(['event_id' => $event->id, 'path' => "p{$i}.jpg", 'thumb_path' => "p{$i}.jpg", 'chapter_id' => $i ? $dinner->id : null, 'taken_at' => now()->subWeek()->addSeconds($i)]);
    }
    $this->actingAs($guest)->post(route('batches.store', $event), ['kind' => 'album'])->assertForbidden();
    $this->actingAs($event->host)->post(route('batches.store', $event), ['kind' => 'album'])->assertRedirect();
    $batch = PhotoBatch::sole();

    lookOver($event->host, $batch);
    $picks = Photo::query()->orderBy('id')->get()->map(fn (Photo $p) => $p->look['pick']);
    expect($picks)->not->toContain('out');

    $this->put(route('batches.publish', $batch), ['photos' => Photo::query()->get()->map(fn (Photo $p) => ['id' => $p->id, 'pick' => $p->id === 3 ? 'highlight' : 'out', 'moment' => null])->all()])->assertRedirect();
    expect(Photo::query()->where('screening', 'clear')->count())->toBe(3)
        ->and(Photo::query()->where('highlight', true)->pluck('id')->all())->toBe([3])
        ->and(Photo::query()->where('chapter_id', $dinner->id)->count())->toBe(2);

    $this->delete(route('batches.destroy', $batch))->assertRedirect();
    expect(Photo::query()->count())->toBe(3);
});

it('leads each moment with a few photos, always with room for the guest of honor', function () {
    [$event, $guest] = partyWithGuest();
    $event->honorees()->attach($guest->person_id);
    $photos = collect(range(1, 20))->map(fn (int $i) => Photo::factory()->create([
        'event_id' => $event->id, 'taken_at' => now()->subWeek()->addMinutes($i), 'highlight' => $i <= 15, 'score' => $i === 1 ? 2 : 8,
    ]));
    $photos[0]->people()->attach($guest->person_id);

    $this->actingAs($guest)->get(route('events.show', $event))->assertInertia(fn (Assert $page) => $page
        ->where('event.honorees.0.id', $guest->person_id)
        ->where('album.photos', 20)
        ->has('moments', 1)->where('moments.0.count', 20)->has('moments.0.photos', 6)
        ->where('moments.0.photos.0.id', $photos[0]->id));
    $this->get(route('events.slideshow', [$event, 'highlights' => 1]))->assertInertia(fn (Assert $page) => $page->has('slides', 11));
});

it('saves the guest of honor with the event', function () {
    $host = User::factory()->host()->forPerson()->create();
    $star = User::factory()->forPerson()->create();
    $this->actingAs($host)->post(route('events.store'), ['title' => 'Birthday', 'starts_at' => '2027-03-01 12:00', 'status' => 'draft', 'honorees' => [$star->person_id]])->assertRedirect();

    expect(Event::sole()->honorees->pluck('id')->all())->toBe([$star->person_id]);
});

it('tells a burst from a change of subject by the clock and the picture', function () {
    $shot = fn (string $time, string $print) => (object) ['taken_at' => now()->setTimeFromTimeString($time), 'fingerprint' => $print];
    $one = str_repeat('00', 32);
    $close = str_repeat('07', 32); // 96 bits apart
    $shots = collect([$shot('12:00:00', $one), $shot('12:00:01', $close), $shot('12:00:20', $one), $shot('12:01:00', $one), $shot('12:30:00', $one)]);

    expect(PhotoSense::bursts($shots)->map->count()->all())->toBe([2, 1, 1, 1])
        ->and(PhotoSense::bursts($shots, maybe: true)->map->count()->all())->toBe([2, 2, 1]);
});
