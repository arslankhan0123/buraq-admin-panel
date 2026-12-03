<x-mail::message>
# Hello {{ $user->name }},

@if ($isNew)
An account has been created for you at **{{ $appName }}**.
@else
Your account at **{{ $appName }}** has been updated.
@endif

<x-mail::panel>
**Login email:** {{ $user->email }}<br>
**Password:** {{ $plainPassword ?: 'unchanged' }}<br>
**Role:** {{ $user->roleLabel() }}
</x-mail::panel>

<x-mail::button :url="$loginUrl">
Sign in
</x-mail::button>

Thanks,<br>
{{ $appName }}
</x-mail::message>
