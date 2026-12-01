<x-mail::message>
# {{ $isNew ? 'Welcome, '.$tenant->owner_name.'!' : 'Hello '.$tenant->owner_name.',' }}

@if ($isNew)
Your workspace **{{ $tenant->name }}** has been created on {{ config('app.name') }}.
@else
Your workspace **{{ $tenant->name }}** has been updated by the administrator.
@endif

<x-mail::panel>
**Login email:** {{ $tenant->email }}<br>
@if ($plainPassword)
**Password:** {{ $plainPassword }}<br>
@else
**Password:** unchanged<br>
@endif
**Plan:** {{ $tenant->plan?->name ?? '—' }}<br>
@if ($tenant->subscription_ends_at)
**Subscription valid until:** {{ $tenant->subscription_ends_at->format('d M Y') }}
@endif
</x-mail::panel>

<x-mail::button :url="$loginUrl">
Sign in to your panel
</x-mail::button>

For your security, please change your password after signing in (Settings → Security).

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
