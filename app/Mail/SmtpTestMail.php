<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SmtpTestMail extends Mailable
{
    use Queueable;

    public function __construct(public string $tenantName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'SMTP test from '.$this->tenantName);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.smtp-test');
    }
}
