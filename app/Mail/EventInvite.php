<?php

namespace App\Mail;

use App\Models\Event;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * The invitation: the event's name and when, and one personal link that
 * signs the guest in and opens the event page, so nobody has to set up an
 * account to see it or RSVP.
 */
class EventInvite extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Event $event, public User $guest) {}

    public static function link(Event $event, User $guest): string
    {
        $until = ($event->ends_at ?? $event->starts_at)->copy()->addDays(60);

        return URL::temporarySignedRoute('invite.open', $until, ['event' => $event->id, 'user' => $guest->id]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You're invited: {$this->event->title}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.event-invite', with: [
            'url' => self::link($this->event, $this->guest),
            'when' => $this->event->all_day
                ? $this->event->starts_at->format('l, F j')
                : $this->event->starts_at->format('l, F j \a\t g:i A'),
            'host' => $this->event->host->label(),
        ]);
    }
}
