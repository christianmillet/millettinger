<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * One button that signs them in. A host's welcome (JOIN) lasts a week, since
 * nobody is waiting at the screen for it; the ones people ask for are short.
 */
class SignInLink extends Mailable
{
    use Queueable, SerializesModels;

    public const MINUTES = 30;

    public const JOIN_DAYS = 7;

    public const SIGN_IN = 'sign-in';

    public const PASSWORD = 'password';

    public const JOIN = 'join';

    public function __construct(public User $user, public string $for = self::SIGN_IN) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->for) {
            self::JOIN => 'Welcome to '.config('app.name'),
            self::PASSWORD => 'Choose a new password for '.config('app.name'),
            default => 'Your sign-in link for '.config('app.name'),
        });
    }

    public function content(): Content
    {
        $joining = $this->for === self::JOIN;

        return new Content(
            markdown: 'mail.sign-in-link',
            with: [
                'url' => URL::temporarySignedRoute(
                    'login.link',
                    $joining ? now()->addDays(self::JOIN_DAYS) : now()->addMinutes(self::MINUTES),
                    ['user' => $this->user->id, 'for' => $this->for],
                ),
                'lasts' => $joining ? self::JOIN_DAYS.' days' : self::MINUTES.' minutes',
            ],
        );
    }
}
