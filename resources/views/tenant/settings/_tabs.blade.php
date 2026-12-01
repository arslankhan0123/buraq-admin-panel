<div class="tabs">
    <a href="{{ route('tenant.settings.profile') }}" class="{{ request()->routeIs('tenant.settings.profile*') ? 'active' : '' }}">Profile & security</a>
    @if ($ctx->can('manage-settings'))
        <a href="{{ route('tenant.settings.smtp') }}" class="{{ request()->routeIs('tenant.settings.smtp*') ? 'active' : '' }}">Email (SMTP)</a>
    @endif
    <a href="{{ route('tenant.subscription') }}">Subscription</a>
</div>
