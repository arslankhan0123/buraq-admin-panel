<x-mail::message>
# Hello {{ $user->name }},

@if ($isNew)
An account has been created for you at **{{ $tenant->name }}**.
@else
Your account at **{{ $tenant->name }}** has been updated.
@endif

<x-mail::panel>
**Login email:** {{ $user->email }}<br>
**Password:** {{ $plainPassword ?: 'unchanged' }}<br>
**Role:** {{ \App\Models\TenantScoped\TenantUser::ROLES[$user->role] ?? $user->role }}
</x-mail::panel>

<x-mail::button :url="$loginUrl">
Sign in
</x-mail::button>

Thanks,<br>
{{ $tenant->name }}
</x-mail::message>
