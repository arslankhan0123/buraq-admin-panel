<div class="tabs">
    <a href="{{ route('admin.settings.profile') }}" class="{{ request()->routeIs('admin.settings.profile*') ? 'active' : '' }}">Profile & security</a>
    @can('settings.smtp')
        <a href="{{ route('admin.settings.smtp') }}" class="{{ request()->routeIs('admin.settings.smtp*') ? 'active' : '' }}">Email (SMTP)</a>
    @endcan
</div>
