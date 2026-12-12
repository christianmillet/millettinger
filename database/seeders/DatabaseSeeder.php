<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\Group;
use App\Models\Household;
use App\Models\Person;
use App\Models\User;
use App\Support\Family;
use App\Support\GuestList;
use Illuminate\Database\Seeder;

/**
 * A small made-up family to click around in locally: three generations,
 * three households, a friends group and two events. Not real people.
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

        $friends = Group::create(['name' => 'Family friends', 'created_by' => $admin->id]);
        $friends->members()->attach($friend->id);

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
        GuestList::set($july, ['households' => [$smiths->id], 'groups' => [$friends->id], 'people' => [$cousin->id]]);
    }
}
