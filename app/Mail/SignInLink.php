<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class SignInLink extends Mailable
{
    use Queueable, SerializesModels;

    public const MINUTES = 30;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your sign-in link for '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.sign-in-link',
            with: [
                'url' => URL::temporarySignedRoute('login.link', now()->addMinutes(self::MINUTES), ['user' => $this->user->id]),
                'minutes' => self::MINUTES,
            ],
        );
    }
}
