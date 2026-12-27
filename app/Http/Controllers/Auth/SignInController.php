<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\SignInLink;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members sign in with their email and a password, and stay signed in on that
 * device. An emailed link is how they first get in, and the way back when the
 * password is forgotten. Hosts invite people, so there is no registration; an
 * unknown address gets the same answers as a known one, so neither form can
 * be used to probe who is on the list.
 */
class SignInController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/SignIn');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'That doesn’t look like an email address.',
            'password.required' => 'Enter your password.',
        ]);
        $email = strtolower(trim($validated['email']));

        $key = 'password:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['password' => 'Too many tries. Wait a minute, or have a link emailed to you.']);
        }

        $signedIn = Auth::attempt([
            fn ($query) => $query->whereRaw('lower(email) = ?', [$email]),
            'password' => $validated['password'],
        ], $request->boolean('remember'));

        if (! $signedIn) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages(['password' => 'That email and password don’t match. If you haven’t chosen a password yet, have a link emailed to you.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    /** Emails a link: to sign in, or to choose a new password when the old one is forgotten. */
    public function send(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email'], 'forgot' => ['boolean']], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'That doesn’t look like an email address.',
        ]);
        $email = strtolower(trim($validated['email']));

        $key = 'sign-in:'.$email;

        if (! RateLimiter::tooManyAttempts($key, 5)) {
            RateLimiter::hit($key, 600);
            $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

            if ($user) {
                Mail::to($user->email)->send(new SignInLink($user, $request->boolean('forgot') ? SignInLink::PASSWORD : SignInLink::SIGN_IN));
            }
        }

        return back()->with('status', 'If that address is on the family list, a link is on its way. Check your email.');
    }

    public function link(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'This sign-in link has expired. Ask for a new one.');

        // A welcome link lasts for days, so it stops working once they have joined.
        if ($request->query('for') === SignInLink::JOIN && $user->hasPassword()) {
            return $request->user()?->is($user)
                ? redirect()->route('home')
                : redirect()->route('login')->with('status', 'You’ve already joined. Sign in with your email and password.');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

        if (! $user->hasPassword() || $request->query('for') === SignInLink::PASSWORD) {
            PasswordController::allowWithoutCurrent($request, $user);

            return redirect()->route('password.edit');
        }

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Only this device: a plain logout would also end "keep me signed in" on their others.
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
