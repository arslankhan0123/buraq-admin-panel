@extends('layouts.app')
@php $editing = $plan->exists; @endphp
@section('title', $editing ? 'Edit plan' : 'New plan')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.plans.index') }}">Plans</a> / <span>{{ $editing ? $plan->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit plan' : 'Create a plan' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('admin.plans.update', $plan) : route('admin.plans.store') }}">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="grid grid-main">
        <div class="card">
            <div class="card-head"><h3>Plan details</h3></div>
            <div class="card-body form-grid">
                <x-field name="name" label="Name" :value="$plan->name" required placeholder="Business" />
                <x-field name="price" type="number" step="0.01" min="0" label="Price (USD)" :value="$plan->price" required />
                <x-field name="billing_cycle" label="Billing cycle" :value="$plan->billing_cycle" :options="['monthly' => 'Monthly', 'yearly' => 'Yearly']" required />
                <x-field name="duration_days" type="number" min="1" label="Days per period" :value="$plan->duration_days" required />
                <x-field name="description" type="textarea" label="Description" :value="$plan->description" span />
            </div>
        </div>
        <div class="grid" style="gap:20px;align-content:start">
            <div class="card">
                <div class="card-head"><div><h3>Limits</h3><p>Maximum records per tenant</p></div></div>
                <div class="card-body grid" style="gap:16px">
                    <x-field name="max_users" type="number" min="0" label="Users (0 = unlimited)" :value="$plan->max_users" required />
                    <x-field name="max_companies" type="number" min="0" label="Companies (0 = unlimited)" :value="$plan->max_companies" required />
                    <x-field name="max_sites" type="number" min="0" label="Sites (0 = unlimited)" :value="$plan->max_sites" required />
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h3>Features</h3></div>
                <div class="card-body">
                    <div class="chips">
                        @php $selected = old('features', $plan->features ?? []); @endphp
                        @foreach (\App\Models\Plan::FEATURES as $key => $label)
                            <label class="chip-check"><input type="checkbox" name="features[]" value="{{ $key }}" @checked(in_array($key, $selected))> {{ $label }}</label>
                        @endforeach
                    </div>
                    <label class="checkbox mt-3"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan->is_active))> Plan is active (shown on the home page and when creating tenants)</label>
                </div>
            </div>
            <div class="form-actions">
                <a href="{{ route('admin.plans.index') }}" class="btn btn-ghost">Cancel</a>
                <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save plan' : 'Create plan' }}</button>
            </div>
        </div>
    </div>
</form>
@endsection
