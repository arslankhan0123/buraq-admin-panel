<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Login details sent to a user created (or updated) from the panel. */
class UserCredentialsMail extends Mailable
{
    use Queueable;

    public function __construct(
        public User $user,
        public ?string $plainPassword,
        public bool $isNew = true,
    ) {}

    public function envelope(): Envelope
    {
        $app = config('app.name');

        return new Envelope(
            subject: $this->isNew ? "Your {$app} account is ready" : "Your {$app} account was updated",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.user-credentials', with: [
            'loginUrl' => route('login'),
            'appName' => config('app.name'),
        ]);
    }
}
