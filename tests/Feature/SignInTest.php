<?php

use App\Mail\PasswordSaved;
use App\Mail\SignInLink;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

it('emails a sign-in link to someone on the list', function () {
    Mail::fake();
    $user = User::factory()->create(['email' => 'ruth@example.com']);

    $this->post(route('login.send'), ['email' => 'Ruth@Example.com'])->assertSessionHas('status');

    Mail::assertSent(SignInLink::class, fn (SignInLink $mail) => $mail->hasTo('ruth@example.com') && $mail->user->is($user));
});

it('gives the same answer for an unknown address and sends nothing', function () {
    Mail::fake();

    $this->post(route('login.send'), ['email' => 'stranger@example.com'])->assertSessionHas('status');

    Mail::assertNothingSent();
});

it('signs in with a valid link and refuses a tampered one', function () {
    $user = User::factory()->withPassword()->create();
    $url = URL::temporarySignedRoute('login.link', now()->addMinutes(30), ['user' => $user->id]);

    $this->get($url.'x')->assertForbidden();
    $this->assertGuest();

    $this->get($url)->assertRedirect(route('home'));
    $this->assertAuthenticatedAs($user);
});

it('refuses an expired link', function () {
    $user = User::factory()->create();
    $url = URL::temporarySignedRoute('login.link', now()->subMinute(), ['user' => $user->id]);

    $this->get($url)->assertForbidden();
    $this->assertGuest();
});

it('sends guests to sign in', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

it('puts the Frambly logo at the top of the email', function () {
    $html = (new SignInLink(User::factory()->create()))->render();

    expect($html)->toContain(asset('images/frambly-logo.png'))
        ->and(public_path('images/frambly-logo.png'))->toBeFile();
});

function signInUrl(User $user, string $for, mixed $until = null): string
{
    return URL::temporarySignedRoute('login.link', $until ?? now()->addMinutes(30), ['user' => $user->id, 'for' => $for]);
}

it('signs a member in with their password and remembers the device', function () {
    $user = User::factory()->withPassword()->create(['email' => 'Ruth@example.com']);

    $this->post(route('login.store'), ['email' => 'ruth@Example.com', 'password' => 'maple-street', 'remember' => true])
        ->assertRedirect(route('home'))
        ->assertCookie(Auth::guard()->getRecallerName());
    $this->assertAuthenticatedAs($user);
});

it('does not remember the device when asked not to', function () {
    User::factory()->withPassword()->create(['email' => 'ruth@example.com']);

    $this->post(route('login.store'), ['email' => 'ruth@example.com', 'password' => 'maple-street', 'remember' => false])
        ->assertCookieMissing(Auth::guard()->getRecallerName());
    $this->assertAuthenticated();
});

it('gives one answer for a wrong password, an unknown address and a login with no password', function () {
    User::factory()->withPassword()->create(['email' => 'ruth@example.com']);
    User::factory()->create(['email' => 'new@example.com']);

    $answers = collect(['ruth@example.com', 'stranger@example.com', 'new@example.com'])->map(function (string $email) {
        $this->post(route('login.store'), ['email' => $email, 'password' => 'wrong'])->assertSessionHasErrors('password');

        return session('errors')->first('password');
    });

    expect($answers->unique())->toHaveCount(1);
    $this->assertGuest();
});

it('stops guessing after five wrong passwords', function () {
    User::factory()->withPassword()->create(['email' => 'ruth@example.com']);
    foreach (range(1, 5) as $try) {
        $this->post(route('login.store'), ['email' => 'ruth@example.com', 'password' => 'wrong']);
    }

    $this->post(route('login.store'), ['email' => 'ruth@example.com', 'password' => 'maple-street'])->assertSessionHasErrors('password');
    $this->assertGuest();
});

it('takes someone new from the link to choosing a password, then to the page they wanted', function () {
    Mail::fake();
    $user = User::factory()->create();
    $this->get(route('calendar'))->assertRedirect(route('login'));

    $this->get(signInUrl($user, SignInLink::JOIN))->assertRedirect(route('password.edit'));
    $this->put(route('password.update'), ['password' => 'short'])->assertSessionHasErrors('password');
    $this->put(route('password.update'), ['password' => 'maple-street'])->assertRedirect(route('calendar'));

    expect(Hash::check('maple-street', $user->fresh()->password))->toBeTrue();
    Mail::assertSent(PasswordSaved::class, fn (PasswordSaved $mail) => $mail->hasTo($user->email));
});

it('retires the welcome link once they have joined', function () {
    $user = User::factory()->withPassword()->create();

    $this->get(signInUrl($user, SignInLink::JOIN, now()->addDays(5)))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('asks for the current password to change it', function () {
    Mail::fake();
    $user = User::factory()->withPassword()->create();

    $this->actingAs($user)->put(route('password.update'), ['password' => 'new-password'])->assertSessionHasErrors('current_password');
    $this->put(route('password.update'), ['current_password' => 'wrong', 'password' => 'new-password'])->assertSessionHasErrors('current_password');
    $this->put(route('password.update'), ['current_password' => 'maple-street', 'password' => 'new-password'])->assertSessionHasNoErrors();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
});

it('lets a forgotten password be replaced from the emailed link, once', function () {
    Mail::fake();
    $user = User::factory()->withPassword()->create();
    $this->post(route('login.send'), ['email' => $user->email, 'forgot' => true]);
    Mail::assertSent(SignInLink::class, fn (SignInLink $mail) => $mail->for === SignInLink::PASSWORD);

    $this->get(signInUrl($user, SignInLink::PASSWORD))->assertRedirect(route('password.edit'));
    $this->put(route('password.update'), ['password' => 'new-password'])->assertSessionHasNoErrors();
    $this->put(route('password.update'), ['password' => 'another-one'])->assertSessionHasErrors('current_password');

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
});

it('signs out other devices when the password changes, but not when signing out here', function () {
    Mail::fake();
    config(['session.driver' => 'database']);
    $user = User::factory()->withPassword()->create();
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $token = $user->remember_token;

    $this->actingAs($user)->post(route('logout'));
    expect($user->fresh()->remember_token)->toBe($token);
    $this->assertDatabaseHas('sessions', ['id' => 'other-device']);

    $this->actingAs($user->fresh())->put(route('password.update'), ['current_password' => 'maple-street', 'password' => 'new-password']);
    expect($user->fresh()->remember_token)->not->toBe($token);
    $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
});
