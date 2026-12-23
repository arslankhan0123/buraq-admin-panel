<div class="tabs">
    <a href="{{ route('admin.settings.profile') }}" class="{{ request()->routeIs('admin.settings.profile*') ? 'active' : '' }}">Profile & security</a>
    @can('settings.company')
        <a href="{{ route('admin.settings.company') }}" class="{{ request()->routeIs('admin.settings.company*') ? 'active' : '' }}">Company details</a>
    @endcan
    @can('settings.smtp')
        <a href="{{ route('admin.settings.smtp') }}" class="{{ request()->routeIs('admin.settings.smtp*') ? 'active' : '' }}">Email (SMTP)</a>
    @endcan
    @can('settings.maintenance')
        <a href="{{ route('admin.settings.maintenance') }}" class="{{ request()->routeIs('admin.settings.maintenance*') ? 'active' : '' }}">Maintenance</a>
    @endcan
</div>
