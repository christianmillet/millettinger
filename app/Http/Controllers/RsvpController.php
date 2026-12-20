<?php

namespace App\Http\Controllers;

use App\Http\Requests\RsvpRequest;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;

/**
 * One person answers for their whole household; each person's answer is
 * kept on its own row, so head counts stay per person.
 */
class RsvpController extends Controller
{
    public function update(RsvpRequest $request, Event $event): RedirectResponse
    {
        $me = $request->user()->person;

        foreach ($request->validated('answers') as $answer) {
            $rsvp = $event->rsvps()->with('person')->where('person_id', $answer['person_id'])->first();

            $mayAnswer = $rsvp && ($rsvp->person_id === $me->id
                || ($me->household_id !== null && $rsvp->person->household_id === $me->household_id));

            abort_unless($mayAnswer, 403, 'You can only answer for people in your household.');

            $rsvp->update([
                'status' => $answer['status'],
                'responded_by' => $me->id,
                'responded_at' => now(),
                'note' => $request->validated('note'),
            ]);
        }

        return back()->with('status', 'Thanks! Your RSVP is saved.');
    }
}
