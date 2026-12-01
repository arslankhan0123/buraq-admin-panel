<?php

namespace App\Mail;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent by the master admin when a tenant is created or updated.
 */
class TenantCredentialsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public ?string $plainPassword,
        public bool $isNew = true,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->isNew
                ? 'Welcome to '.config('app.name').' – your login details'
                : 'Your '.config('app.name').' account was updated',
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.tenant-credentials', with: [
            'loginUrl' => route('login'),
        ]);
    }
}
