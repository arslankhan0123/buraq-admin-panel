<x-mail::message>
# Hello {{ $user->name }},

Your administrator sent you this link to choose a new password for **{{ $appName }}**. You use it for the mobile app and, if you have access, for the admin panel.

<x-mail::button :url="$url">
Choose a new password
</x-mail::button>

The link works for {{ $minutes }} minutes. Your current password stays the same until you choose a new one.

Thanks,<br>
{{ $appName }}
</x-mail::message>
