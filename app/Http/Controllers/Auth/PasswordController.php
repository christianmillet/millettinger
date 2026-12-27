<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordSaved;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Choosing a password is what makes someone a member: from then on they sign
 * in on any device without waiting for an email. Changing it asks for the
 * current one, unless they just came in from a "forgot password" link.
 */
class PasswordController extends Controller
{
    private const EMAILED = 'password.emailed';

    /** Remember that this session came from their own inbox, which stands in for the current password. */
    public static function allowWithoutCurrent(Request $request, User $user): void
    {
        $request->session()->put(self::EMAILED, ['user' => $user->id, 'until' => now()->addMinutes(30)->timestamp]);
    }

    public function edit(Request $request): Response
    {
        return Inertia::render('Auth/Password', [
            'email' => $request->user()->email,
            'joining' => ! $request->user()->hasPassword(),
            'needsCurrent' => $this->needsCurrent($request),
            'next' => $request->session()->get('url.intended', route('home')),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $joining = ! $user->hasPassword();

        $validated = $request->validate([
            'current_password' => $this->needsCurrent($request) ? ['required', 'current_password'] : ['nullable'],
            'password' => ['required', 'string', Password::min(8), 'max:200'],
        ], [
            'current_password.required' => 'Enter your current password.',
            'current_password.current_password' => 'That isn’t your current password.',
            'password.required' => 'Choose a password.',
            'password.min' => 'Use at least 8 characters.',
        ]);

        // A new remember token and no other sessions: every other device has to sign in again.
        $user->forceFill(['password' => $validated['password'], 'remember_token' => Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)->delete();
        }

        $request->session()->forget(self::EMAILED);
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        // The password is saved either way; a mail hiccup shouldn't look like it wasn't.
        rescue(fn () => Mail::to($user->email)->send(new PasswordSaved($user)));

        return redirect()->intended(route('home'))->with('status', $joining
            ? 'You’re a member. You’ll stay signed in here, and on any other device you can sign in with your email and password.'
            : 'Your new password is saved. Any other devices have been signed out.');
    }

    private function needsCurrent(Request $request): bool
    {
        $emailed = $request->session()->get(self::EMAILED);

        return $request->user()->hasPassword()
            && ! ($emailed && $emailed['user'] === $request->user()->id && $emailed['until'] > now()->timestamp);
    }
}
