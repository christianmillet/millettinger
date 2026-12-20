<?php

namespace Database\Seeders;

use App\Enums\Audience;
use App\Enums\EventStatus;
use App\Enums\MomentKind;
use App\Enums\Role;
use App\Models\Event;
use App\Models\Household;
use App\Models\Moment;
use App\Models\Person;
use App\Models\Pet;
use App\Models\Place;
use App\Models\Tribe;
use App\Models\User;
use App\Services\PhotoFilter\NoFilter;
use App\Services\PhotoFilter\PhotoFilter;
use App\Services\PhotoStore;
use App\Support\Family;
use App\Support\GuestList;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * A small made-up family to click around in locally: three generations,
 * three households, a few tribes and two events. Not real people.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $grands = Household::create(['name' => 'Grandma & Grandpa', 'city' => 'Dallas', 'state' => 'TX']);
        $smiths = Household::create(['name' => 'The Smiths', 'city' => 'Austin', 'state' => 'TX']);
        $jones = Household::create(['name' => 'The Joneses', 'city' => 'Denver', 'state' => 'CO']);

        $person = fn (string $first, string $last, ?Household $h, string $born, array $extra = []) => Person::create([
            'first_name' => $first, 'last_name' => $last, 'household_id' => $h?->id, 'birth_date' => $born, ...$extra,
        ]);

        $grandpa = $person('Walter', 'Smith', $grands, '1940-03-02');
        $grandma = $person('Ruth', 'Smith', $grands, '1942-07-19', ['maiden_name' => 'Baker']);
        $dad = $person('Tom', 'Smith', $smiths, '1968-05-11');
        $mom = $person('Anne', 'Smith', $smiths, '1970-09-30', ['maiden_name' => 'Clark']);
        $kid1 = $person('Lily', 'Smith', $smiths, '2001-01-15');
        $kid2 = $person('Sam', 'Smith', $smiths, '2004-06-08');
        $aunt = $person('Jane', 'Jones', $jones, '1971-12-01', ['maiden_name' => 'Smith']);
        $uncle = $person('Mark', 'Jones', $jones, '1969-04-22');
        $cousin = $person('Max', 'Jones', $jones, '2003-10-10');
        $friend = $person('Dana', 'Lee', null, '1972-02-14');

        Family::link($grandpa->id, $grandma->id, 'spouse');
        Family::link($dad->id, $mom->id, 'spouse');
        Family::link($aunt->id, $uncle->id, 'spouse');
        foreach ([$dad, $aunt] as $child) {
            Family::link($child->id, $grandpa->id, 'parent');
            Family::link($child->id, $grandma->id, 'parent');
        }
        Family::link($dad->id, $aunt->id, 'sibling');
        foreach ([$kid1, $kid2] as $kid) {
            Family::link($kid->id, $dad->id, 'parent');
            Family::link($kid->id, $mom->id, 'parent');
        }
        Family::link($kid1->id, $kid2->id, 'sibling');
        Family::link($cousin->id, $aunt->id, 'parent');
        Family::link($cousin->id, $uncle->id, 'parent');

        $admin = User::create(['name' => 'Tom Smith', 'email' => 'admin@example.test', 'person_id' => $dad->id, 'role' => Role::Admin]);
        User::create(['name' => 'Jane Jones', 'email' => 'host@example.test', 'person_id' => $aunt->id, 'role' => Role::Host]);
        User::create(['name' => 'Lily Smith', 'email' => 'member@example.test', 'person_id' => $kid1->id, 'role' => Role::Member]);

        // Tribes nest and relate: the Smith tribe holds Tom's and the Joneses;
        // the lake friends are related to the Smiths without being inside them.
        $smithTribe = Tribe::create(['name' => 'The Smith tribe', 'created_by' => $admin->id,
            'description' => 'Walter and Ruth, and everyone who came after.']);
        $smithTribe->members()->attach([$grandpa->id => ['is_steward' => true], $grandma->id => ['is_steward' => false]]);
        $tomTribe = Tribe::create(['name' => 'Tom Smith’s tribe', 'parent_id' => $smithTribe->id, 'created_by' => $admin->id]);
        $tomTribe->members()->attach([$dad->id => ['is_steward' => true], $mom->id => ['is_steward' => false], $kid1->id => ['is_steward' => false], $kid2->id => ['is_steward' => false]]);
        $jonesTribe = Tribe::create(['name' => 'The Jones tribe', 'parent_id' => $smithTribe->id, 'created_by' => $admin->id,
            'description' => 'Denver’s outpost of the Smiths.']);
        $jonesTribe->members()->attach([$aunt->id => ['is_steward' => true], $uncle->id => ['is_steward' => false], $cousin->id => ['is_steward' => false]]);
        $friends = Tribe::create(['name' => 'Lake friends', 'created_by' => $admin->id,
            'description' => 'Not family by blood, family all the same.']);
        $friends->members()->attach([$friend->id => ['is_steward' => false], $dad->id => ['is_steward' => true]]);
        Tribe::relate($smithTribe, $friends, 'Summers at the lake since 1995');

        $christmas = Event::create([
            'title' => 'Christmas Eve at Grandma’s', 'starts_at' => now()->setDate(now()->year, 12, 24)->setTime(17, 0),
            'location' => 'Grandma & Grandpa’s house', 'status' => EventStatus::Published, 'host_id' => $admin->id,
            'description' => 'Dinner, carols and the cousin gift swap.',
        ]);
        GuestList::set($christmas, ['households' => [$grands->id, $smiths->id, $jones->id]]);

        $july = Event::create([
            'title' => 'Fourth of July cookout', 'starts_at' => now()->addYear()->setDate(now()->year + 1, 7, 4)->setTime(16, 0),
            'location' => 'The lake', 'status' => EventStatus::Published, 'host_id' => $admin->id,
        ]);
        GuestList::set($july, ['households' => [$smiths->id], 'tribes' => [$friends->id], 'people' => [$cousin->id]]);

        // A gathering that already happened, with an album and a few words,
        // so the "relive it" side of an event page has something in it.
        $reunion = Event::create([
            'title' => 'Summer reunion at the lake', 'starts_at' => now()->subMonths(5)->setTime(11, 0),
            'ends_at' => now()->subMonths(5)->setTime(20, 0), 'location' => 'The lake', 'status' => EventStatus::Published,
            'host_id' => $admin->id, 'description' => 'Three generations, one dock, too many hot dogs.',
            'stream_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);
        GuestList::set($reunion, ['tribes' => [$smithTribe->id, $friends->id]]);
        $reunion->rsvps()->update(['status' => 'yes', 'responded_at' => now()->subMonths(6)]);

        // Made-up pictures need no image filter.
        app()->instance(PhotoFilter::class, new NoFilter);
        $store = app(PhotoStore::class);
        $picture = function (string $name, array $rgb, bool $tall = false) {
            $file = UploadedFile::fake()->image($name, $tall ? 1200 : 1600, $tall ? 1600 : 1000);
            $img = imagecreatefromjpeg($file->getPathname());
            [$r, $g, $b] = $rgb;
            $w = imagesx($img);
            $h = imagesy($img);
            for ($y = 0; $y < $h; $y += 4) {
                $t = $y / $h;
                imagefilledrectangle($img, 0, $y, $w, $y + 3, imagecolorallocate($img, (int) ($r * (1 - $t * .5)), (int) ($g * (1 - $t * .5)), (int) ($b * (1 - $t * .5))));
            }
            imagejpeg($img, $file->getPathname(), 85);

            return $file;
        };

        if (function_exists('imagecreatetruecolor')) {
            $captions = ['The whole crew on the dock', 'Grandpa at the grill', 'Cannonball contest', 'Sunset from the porch',
                'Cousins on the swing', 'Cake time', 'Fireflies', 'Last swim of the day'];
            $palette = [[38, 84, 124], [239, 71, 111], [255, 209, 102], [6, 214, 160], [17, 138, 178], [7, 59, 76], [242, 132, 130], [132, 165, 157]];
            foreach ($captions as $i => $caption) {
                $photo = $store->store($picture("lake-{$i}.jpg", $palette[$i], $i % 3 === 0), $admin, ['event_id' => $reunion->id, 'caption' => $caption]);
                $photo->people()->attach([$i % 2 ? $kid1->id : $grandpa->id => ['tagged_by' => $admin->id]]);
            }
        }

        // Memories: a week of small things, and one from long ago.
        $biscuit = Pet::create(['household_id' => $smiths->id, 'name' => 'Biscuit', 'species' => 'dog', 'breed' => 'Golden retriever',
            'joined_on' => now()->subDays(4)->toDateString(), 'bio' => 'Eats socks. Loved by all.']);
        $host = User::where('email', 'host@example.test')->sole();
        $moment = function (User $by, array $attrs, array $about = [], array $there = [], array $pets = [], array $tribes = [], array $colors = []) use ($store, $picture) {
            $m = Moment::create([...$attrs, 'posted_by' => $by->id]);
            $m->people()->attach(collect($about)->mapWithKeys(fn ($p) => [$p->id => ['role' => 'about']])
                ->union(collect($there)->mapWithKeys(fn ($p) => [$p->id => ['role' => 'there']]))->all());
            $m->pets()->attach(collect($pets)->pluck('id'));
            $m->tribes()->attach(collect($tribes)->pluck('id'));
            if (function_exists('imagecreatetruecolor')) {
                foreach ($colors as $i => $rgb) {
                    $store->store($picture("m{$m->id}-{$i}.jpg", $rgb, $i === 0), $by, ['moment_id' => $m->id, 'event_id' => $m->event_id]);
                }
            }

            return $m;
        };

        $moment($admin, ['title' => 'Biscuit comes home', 'kind' => MomentKind::NewPet, 'happened_on' => now()->subDays(4)->toDateString(),
            'story' => 'Eight weeks old and already in charge.', 'audience' => Audience::Tribes, 'owner_type' => 'household', 'owner_id' => $smiths->id],
            [$dad, $mom, $kid1, $kid2], [], [$biscuit], [$smithTribe], [[255, 209, 102], [242, 132, 130]]);
        $moment($admin, ['title' => 'Anne in “Our Town”', 'kind' => MomentKind::Performance, 'happened_on' => now()->subDays(1)->toDateString(),
            'story' => 'Opening night. Half the family in row F.', 'audience' => Audience::Tribes,
            'place_id' => Place::create(['name' => 'Zach Theatre'])->id],
            [$mom], [$dad, $kid1, $kid2, $grandma], [], [$smithTribe], [[7, 59, 76], [239, 71, 111], [38, 84, 124]]);
        $moment($host, ['title' => 'Max is engaged!', 'kind' => MomentKind::Engagement, 'happened_on' => now()->subDays(2)->toDateString(),
            'story' => 'She said yes on the trail at Red Rocks.', 'audience' => Audience::Everyone, 'owner_type' => 'household', 'owner_id' => $jones->id],
            [$cousin], [], [], [], [[6, 214, 160]]);
        $moment($admin, ['title' => 'The house on Elm Street', 'kind' => MomentKind::Everyday, 'happened_on' => '1975-06-01', 'date_precision' => 'about',
            'story' => 'Where Tom and Jane grew up.', 'audience' => Audience::Tribes],
            [$grandpa, $grandma, $dad, $aunt], [], [], [$smithTribe], [[132, 165, 157]]);

        $reunion->comments()->create(['user_id' => $admin->id, 'body' => 'Best one yet. Same time next year?']);
        $reunion->comments()->create(['user_id' => User::where('email', 'member@example.test')->value('id'), 'body' => 'Sam still owes me a rematch on the cannonballs.']);
    }
}
