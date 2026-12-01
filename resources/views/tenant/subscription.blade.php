@extends('layouts.app')
@section('title', 'Subscription')
@section('content')
<div class="page-head"><div><h1>Subscription</h1><p>Your plan decides how many users, companies and sites you can have.</p></div></div>

@if (! $tenant->subscriptionActive())
    <div class="alert alert-error"><x-icon name="alert" />
        <span>
            @if (! $tenant->plan_id) Your workspace has no plan yet.
            @else Your subscription expired on {{ $tenant->subscription_ends_at->format('d M Y') }}.
            @endif
            Please contact the administrator to renew. Your data is safe and will be available again once renewed.
        </span>
    </div>
@endif

<div class="grid grid-main">
    <div class="card glow-border">
        <div class="card-head"><h3>Current plan</h3>
            @if ($tenant->subscriptionActive())<span class="badge badge-success">Active</span>@else<span class="badge badge-danger">Inactive</span>@endif
        </div>
        <div class="card-body">
            <div class="flex items-center justify-between wrap gap-3">
                <div>
                    <div style="font-size:24px;font-weight:800">{{ $tenant->plan?->name ?? 'No plan' }}</div>
                    <div class="muted">{{ $tenant->plan?->description }}</div>
                </div>
                @if ($tenant->plan)
                    <div class="price">${{ number_format($tenant->plan->price, 2) }} <small>/ {{ $tenant->plan->billing_cycle === 'yearly' ? 'year' : 'month' }}</small></div>
                @endif
            </div>
            <dl class="kv mt-3">
                <dt>Started</dt><dd>{{ $tenant->subscription_starts_at?->format('d M Y') ?? '—' }}</dd>
                <dt>Ends</dt><dd>{{ $tenant->subscription_ends_at?->format('d M Y') ?? 'No expiry' }}</dd>
                <dt>Limits</dt><dd>{{ $tenant->limitText('users') }} users · {{ $tenant->limitText('companies') }} companies · {{ $tenant->limitText('sites') }} sites</dd>
            </dl>
            @if ($tenant->plan)
            <ul class="feature-list">
                @foreach (\App\Models\Plan::FEATURES as $key => $label)
                    <li class="{{ $tenant->hasFeature($key) ? '' : 'off' }}"><x-icon name="check" /> {{ $label }}</li>
                @endforeach
            </ul>
            @endif
        </div>
    </div>
    <div class="card">
        <div class="card-head"><h3>Available plans</h3></div>
        <div class="list">
            @foreach ($plans as $plan)
                <div class="list-item">
                    <div class="grow"><strong>{{ $plan->name }}</strong><small>{{ \App\Models\Plan::limitText($plan->max_users) }} users · {{ \App\Models\Plan::limitText($plan->max_companies) }} companies · {{ \App\Models\Plan::limitText($plan->max_sites) }} sites</small></div>
                    <strong>${{ number_format($plan->price, 0) }}</strong>
                </div>
            @endforeach
        </div>
        <div class="card-body dim sm" style="border-top:1px solid var(--border)">To upgrade or renew, contact your platform administrator.</div>
    </div>
</div>
@endsection
