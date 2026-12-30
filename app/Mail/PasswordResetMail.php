<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A link to choose a new password, sent from the employee profile page. */
class PasswordResetMail extends Mailable
{
    use Queueable;

    public function __construct(public User $user, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Choose a new password for '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.password-reset', with: [
            'url' => route('password.reset', ['token' => $this->token, 'email' => $this->user->email]),
            'minutes' => config('auth.passwords.users.expire'),
            'appName' => config('app.name'),
        ]);
    }
}
