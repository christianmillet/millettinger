<?php

use App\Enums\Role;
use App\Mail\SignInLink;
use App\Models\Household;
use App\Models\Person;
use App\Models\Tribe;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

it('makes the first admin from the command line', function () {
    $this->artisan('family:admin', ['email' => 'Chris@Example.test', 'first_name' => 'Chris', 'last_name' => 'Millet'])
        ->expectsOutputToContain('Created admin Chris Millet')
        ->expectsOutputToContain('/sign-in/')
        ->assertSuccessful();

    $user = User::sole();
    expect($user->email)->toBe('chris@example.test')
        ->and($user->role)->toBe(Role::Admin)
        ->and($user->person->first_name)->toBe('Chris');
});

it('promotes an existing login to admin', function () {
    $user = User::factory()->forPerson()->create();

    $this->artisan('family:admin', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->role)->toBe(Role::Admin);
});

it('lets a host add someone into a new household, linked and in a tribe, with a login', function () {
    Mail::fake();
    $host = User::factory()->host()->forPerson()->create();
    $tribe = Tribe::factory()->create();

    $this->actingAs($host)->post(route('people.add.store'), [
        'first_name' => 'Rosa', 'last_name' => 'Lopez', 'email' => 'rosa@example.test',
        'household' => 'new', 'household_name' => 'The Lopezes', 'city' => 'Tampa', 'state' => 'FL',
        'relative_id' => $host->person_id, 'relation' => 'cousin',
        'tribes' => [$tribe->id], 'login' => true, 'send_link' => true,
    ])->assertRedirect(route('people.add'));

    $rosa = Person::where('first_name', 'Rosa')->sole();
    expect($rosa->household->name)->toBe('The Lopezes')
        ->and($rosa->user)->not->toBeNull()
        ->and($rosa->tribes()->pluck('tribes.id')->all())->toBe([$tribe->id])
        ->and($host->person->relationships()->where('relative_id', $rosa->id)->value('relation'))->toBe('cousin');
    Mail::assertSent(SignInLink::class, fn ($m) => $m->hasTo('rosa@example.test'));
});

it('adds someone with no email to an existing household, without a login', function () {
    $admin = User::factory()->admin()->create();
    $household = Household::factory()->create();

    $this->actingAs($admin)->post(route('people.add.store'), [
        'first_name' => 'Baby', 'household' => 'existing', 'household_id' => $household->id, 'login' => true,
    ])->assertRedirect();

    $baby = Person::where('first_name', 'Baby')->sole();
    expect($baby->household_id)->toBe($household->id)->and($baby->user)->toBeNull();
});

it('refuses a duplicate email and keeps members out', function () {
    $host = User::factory()->host()->forPerson()->create();

    $this->actingAs($host)->post(route('people.add.store'), [
        'first_name' => 'Dup', 'email' => $host->email, 'household' => 'none',
    ])->assertSessionHasErrors('email');

    $member = User::factory()->forPerson()->create();
    $this->actingAs($member)->get(route('people.add'))->assertForbidden();
    $this->actingAs($member)->post(route('people.add.store'), ['first_name' => 'X', 'household' => 'none'])->assertForbidden();
});

it('lets a host move someone to another household, but not a member', function () {
    $household = Household::factory()->create();
    $member = User::factory()->forPerson()->create();
    $host = User::factory()->admin()->create();

    $this->actingAs($member)->post(route('people.update', $member->person_id), ['first_name' => 'Me', 'household_id' => $household->id]);
    expect($member->person->fresh()->household_id)->toBeNull();

    $this->actingAs($host)->post(route('people.update', $member->person_id), ['first_name' => 'Me', 'household_id' => $household->id]);
    expect($member->person->fresh()->household_id)->toBe($household->id);
});
