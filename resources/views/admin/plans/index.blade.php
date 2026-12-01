@extends('layouts.app')
@section('title', 'Subscription plans')
@section('content')
<div class="page-head">
    <div><h1>Subscription plans</h1><p>Plans set the limits and features each tenant can use.</p></div>
    <a href="{{ route('admin.plans.create') }}" class="btn btn-primary"><x-icon name="plus" /> New plan</a>
</div>

@if ($plans->isEmpty())
    <div class="card empty"><x-icon name="plans" /><h4>No plans yet</h4><p>Create a plan before adding tenants.</p></div>
@else
<div class="grid grid-3">
    @foreach ($plans as $plan)
        <div class="card card-pad {{ $plan->is_active ? '' : '' }}" style="{{ $plan->is_active ? '' : 'opacity:.65' }}">
            <div class="flex items-center justify-between">
                <h3>{{ $plan->name }}</h3>
                @if ($plan->is_active)<span class="badge badge-success">Active</span>@else<span class="badge badge-muted">Hidden</span>@endif
            </div>
            <p class="muted sm mt-1">{{ $plan->description ?: '—' }}</p>
            <div class="price mt-3">${{ number_format($plan->price, 2) }} <small>/ {{ $plan->billing_cycle === 'yearly' ? 'year' : 'month' }}</small></div>
            <div class="dim sm">{{ $plan->duration_days }} days per period · {{ $plan->tenants_count }} tenants</div>
            <ul class="feature-list">
                <li><x-icon name="check" /> {{ \App\Models\Plan::limitText($plan->max_users) }} users</li>
                <li><x-icon name="check" /> {{ \App\Models\Plan::limitText($plan->max_companies) }} companies</li>
                <li><x-icon name="check" /> {{ \App\Models\Plan::limitText($plan->max_sites) }} sites</li>
                @foreach (\App\Models\Plan::FEATURES as $key => $label)
                    <li class="{{ $plan->hasFeature($key) ? '' : 'off' }}"><x-icon name="check" /> {{ $label }}</li>
                @endforeach
            </ul>
            <div class="flex gap-2 mt-3">
                <a href="{{ route('admin.plans.edit', $plan) }}" class="btn btn-sm" style="flex:1"><x-icon name="edit" /> Edit</a>
                <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" data-confirm="Delete the {{ $plan->name }} plan?">
                    @csrf @method('DELETE') <button class="btn btn-sm btn-danger btn-icon" title="Delete"><x-icon name="trash" /></button>
                </form>
            </div>
        </div>
    @endforeach
</div>
@endif
@endsection
