<?php

use App\Enums\Role;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Services\PhotoFilter\NoFilter;
use App\Services\PhotoFilter\PhotoFilter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    app()->instance(PhotoFilter::class, new NoFilter);
    $this->folder = sys_get_temp_dir().'/import-'.uniqid();
    File::makeDirectory("{$this->folder}/photos", recursive: true);
    File::put("{$this->folder}/event.json", json_encode([
        'title' => 'Winter party', 'starts_at' => '2026-12-24 12:00', 'location' => 'The Smiths’', 'description' => 'Bring a side.',
    ]));
    foreach ([300, 400] as $w) {
        $image = UploadedFile::fake()->image("{$w}.jpg", $w, 200);
        copy($image->getPathname(), "{$this->folder}/photos/{$w}.jpg");
    }
});

afterEach(fn () => File::deleteDirectory($this->folder));

it('adds the event and its album, once', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);

    $this->artisan('event:import', ['folder' => $this->folder])->assertSuccessful();
    $this->artisan('event:import', ['folder' => $this->folder])->assertSuccessful();

    $event = Event::sole();
    expect($event->host_id)->toBe($admin->id)
        ->and($event->starts_at->format('Y-m-d H:i'))->toBe('2026-12-24 12:00')
        ->and(Photo::where('event_id', $event->id)->count())->toBe(2)
        ->and(Photo::first()->taken_on->toDateString())->toBe('2026-12-24');
});

it('puts files in the order they were taken, going by a dated file name', function () {
    User::factory()->create(['role' => Role::Admin]);
    rename("{$this->folder}/photos/400.jpg", "{$this->folder}/photos/IMG_20261223_180000.jpg");

    $this->artisan('event:import', ['folder' => $this->folder])->assertSuccessful();

    expect(Photo::orderBy('id')->pluck('width')->all())->toBe([400, 300])
        ->and(Photo::orderBy('id')->first()->taken_on->toDateString())->toBe('2026-12-23');
});

it('splits the album into chapters by time and sets the cover', function () {
    User::factory()->create(['role' => Role::Admin]);
    rename("{$this->folder}/photos/300.jpg", "{$this->folder}/photos/20261224-123000.jpg");
    rename("{$this->folder}/photos/400.jpg", "{$this->folder}/photos/20261224-143000.jpg");
    File::put("{$this->folder}/event.json", json_encode([
        'title' => 'Winter party', 'starts_at' => '2026-12-24 12:00', 'cover' => '20261224-143000.jpg',
        'chapters' => [['title' => 'Gifts', 'from' => '2026-12-24 14:00'], ['title' => 'Lunch', 'from' => '2026-12-24 12:00']],
    ]));

    $this->artisan('event:import', ['folder' => $this->folder])->assertSuccessful();
    $this->artisan('event:import', ['folder' => $this->folder])->assertSuccessful();

    $event = Event::sole();
    expect($event->chapters()->pluck('title')->all())->toBe(['Lunch', 'Gifts'])
        ->and(Photo::with('chapter')->orderBy('id')->get()->pluck('chapter.title')->all())->toBe(['Lunch', 'Gifts'])
        ->and($event->coverPhoto->width)->toBe(400);
});

it('adds nothing without a host login or a readable event.json', function () {
    $this->artisan('event:import', ['folder' => $this->folder])->assertFailed();
    User::factory()->create(['role' => Role::Admin]);
    $this->artisan('event:import', ['folder' => '/nowhere'])->assertFailed();

    expect(Event::count())->toBe(0);
});
