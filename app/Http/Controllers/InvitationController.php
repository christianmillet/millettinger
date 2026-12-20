<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Mail\EventInvite;
use App\Models\Event;
use App\Models\Rsvp;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

/**
 * The gateway: the host sends the invitations, and each guest's link signs
 * them in and opens the event page. Guests with an email but no login get
 * one made for them on the way.
 */
class InvitationController extends Controller
{
    public function send(Request $request, Event $event): RedirectResponse
    {
        $this->authorize('update', $event);
        $resend = $request->boolean('resend');

        $rsvps = $event->rsvps()->with('person.user')
            ->when(! $resend, fn ($q) => $q->whereNull('invited_at'))
            ->get();

        [$sent, $noEmail] = [0, []];

        foreach ($rsvps as $rsvp) {
            /** @var Rsvp $rsvp */
            $person = $rsvp->person;
            $guest = $person->user;

            if (! $guest && blank($person->email)) {
                $noEmail[] = $person->displayName();

                continue;
            }

            $guest ??= User::query()->where('email', $person->email)->first()
                ?? User::create(['name' => $person->displayName(), 'email' => $person->email, 'person_id' => $person->id, 'role' => Role::Member]);

            Mail::to($guest->email)->send(new EventInvite($event, $guest));
            $rsvp->update(['invited_at' => now()]);
            $sent++;
        }

        $message = $sent === 1 ? '1 invitation sent.' : "{$sent} invitations sent.";
        if ($noEmail) {
            $message .= ' No email on file for '.implode(', ', $noEmail).'; someone in their household can RSVP for them.';
        }

        return back()->with('status', $message);
    }

    public function open(Request $request, Event $event, User $user): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'This invitation link has expired. Ask the host to send it again.');

        if (! Auth::check() || Auth::id() !== $user->id) {
            Auth::login($user, remember: true);
            $request->session()->regenerate();
        }
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

        return redirect()->route('events.show', $event);
    }
}
