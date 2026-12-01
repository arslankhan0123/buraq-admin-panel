<?php

namespace App\Mail;

use App\Models\Tenant;
use App\Models\TenantScoped\TenantUser;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent by a tenant to one of its users (through the tenant's own SMTP
 * when configured).
 */
class UserCredentialsMail extends Mailable
{
    use Queueable;

    public function __construct(
        public Tenant $tenant,
        public TenantUser $user,
        public ?string $plainPassword,
        public bool $isNew = true,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->isNew
                ? 'Your '.$this->tenant->name.' account is ready'
                : 'Your '.$this->tenant->name.' account was updated',
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.user-credentials', with: [
            'loginUrl' => route('login'),
        ]);
    }
}
