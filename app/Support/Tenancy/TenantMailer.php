<?php

namespace App\Support\Tenancy;

use App\Models\TenantScoped\Setting;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Sends mail on behalf of the current tenant, using the tenant's own SMTP
 * settings when they are configured, and the platform mailer otherwise.
 */
class TenantMailer
{
    public const KEYS = [
        'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password',
        'smtp_encryption', 'mail_from_address', 'mail_from_name',
    ];

    public function configured(): bool
    {
        return filled(Setting::get('smtp_host')) && filled(Setting::get('mail_from_address'));
    }

    public function send(string $to, Mailable $mailable): void
    {
        $tenant = app(TenantDatabaseManager::class)->current();

        if (! $tenant?->hasFeature('smtp_settings') || ! $this->configured()) {
            Mail::to($to)->send($mailable);

            return;
        }

        $s = Setting::many(self::KEYS);

        $mailer = Mail::build([
            'transport' => 'smtp',
            'scheme' => $s['smtp_encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $s['smtp_host'],
            'port' => (int) ($s['smtp_port'] ?: 587),
            'username' => $s['smtp_username'],
            'password' => $s['smtp_password'],
            'timeout' => 15,
        ]);

        $mailable->from($s['mail_from_address'], $s['mail_from_name'] ?: $tenant->name);

        $mailer->to($to)->send($mailable);
    }
}
