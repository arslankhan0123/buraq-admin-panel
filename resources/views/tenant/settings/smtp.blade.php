@extends('layouts.app')
@section('title', 'Email settings')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>Send emails to your users from your own mail server.</p></div></div>
@include('tenant.settings._tabs')

@unless ($allowed)
    <div class="alert alert-warning"><x-icon name="alert" /><span>Custom SMTP is not included in your plan. Emails are sent from the platform's default address. Upgrade your plan to use your own mail server.</span></div>
@endunless

<div class="grid grid-main">
    <form method="POST" action="{{ route('tenant.settings.smtp.update') }}" class="card">
        @csrf @method('PUT')
        <div class="card-head"><div><h3>SMTP server</h3><p>Used when emailing login details to your users.</p></div><x-icon name="mail" style="width:20px;color:var(--accent)" /></div>
        <fieldset class="card-body form-grid" style="border:0;margin:0" @disabled(! $allowed)>
            <x-field name="smtp_host" label="Host" :value="$smtp['smtp_host']" required placeholder="smtp.gmail.com" />
            <x-field name="smtp_port" type="number" label="Port" :value="$smtp['smtp_port'] ?? 587" required />
            <x-field name="smtp_username" label="Username" :value="$smtp['smtp_username']" autocomplete="off" />
            <x-field name="smtp_password" type="password" label="Password" autocomplete="new-password"
                     :hint="filled($smtp['smtp_password']) ? 'Saved (encrypted). Leave blank to keep it.' : 'Stored encrypted.'" />
            <x-field name="smtp_encryption" label="Encryption" :value="$smtp['smtp_encryption'] ?? 'tls'" :options="['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None']" />
            <div></div>
            <x-field name="mail_from_address" type="email" label="From email" :value="$smtp['mail_from_address']" required placeholder="no-reply@yourcompany.com" />
            <x-field name="mail_from_name" label="From name" :value="$smtp['mail_from_name'] ?? $ctx->tenant->name" />
        </fieldset>
        <div class="card-body form-actions" style="border-top:1px solid var(--border)">
            <button class="btn btn-primary" @disabled(! $allowed)><x-icon name="check" /> Save SMTP settings</button>
        </div>
    </form>
    <div class="card" style="align-self:start">
        <div class="card-head"><div><h3>Send a test</h3><p>Check that your settings work.</p></div></div>
        <form method="POST" action="{{ route('tenant.settings.smtp.test') }}" class="card-body grid" style="gap:14px">
            @csrf
            <x-field name="test_email" type="email" label="Send test to" :value="$ctx->email()" required />
            <button class="btn btn-block"><x-icon name="send" /> Send test email</button>
        </form>
    </div>
</div>
@endsection
