<?php

use App\Mail\SignInLink;
use App\Models\User;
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
    $user = User::factory()->create();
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
