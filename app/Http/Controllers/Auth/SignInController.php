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
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sign-in by emailed link: there are no passwords to forget. Hosts invite
 * people, so there is no registration; an unknown address gets the same
 * answer as a known one, so the form can't be used to probe who is on the list.
 */
class SignInController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/SignIn');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email']], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'That doesn’t look like an email address.',
        ]);
        $email = strtolower(trim($validated['email']));

        $key = 'sign-in:'.$email;

        if (! RateLimiter::tooManyAttempts($key, 5)) {
            RateLimiter::hit($key, 600);
            $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

            if ($user) {
                Mail::to($user->email)->send(new SignInLink($user));
            }
        }

        return back()->with('status', 'If that address is on the family list, a sign-in link is on its way. Check your email.');
    }

    public function link(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'This sign-in link has expired. Ask for a new one.');

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

        return redirect()->intended(route('calendar'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
