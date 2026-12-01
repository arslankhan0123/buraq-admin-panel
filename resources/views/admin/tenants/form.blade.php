@extends('layouts.app')
@php $editing = $tenant->exists; @endphp
@section('title', $editing ? 'Edit tenant' : 'New tenant')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.tenants.index') }}">Tenants</a> / <span>{{ $editing ? $tenant->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit tenant' : 'Create a tenant' }}</h1>
        <p>{{ $editing ? 'Changes are emailed to the tenant.' : 'A new database will be created and the login details emailed to the tenant.' }}</p>
    </div>
</div>

<form method="POST" action="{{ $editing ? route('admin.tenants.update', $tenant) : route('admin.tenants.store') }}">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="grid grid-main">
        <div class="grid" style="gap:20px;align-content:start">
            <div class="card">
                <div class="card-head"><div><h3>Organisation</h3><p>Who is this tenant?</p></div></div>
                <div class="card-body form-grid">
                    <x-field name="name" label="Organisation name" :value="$tenant->name" required placeholder="Acme Industries" />
                    @if ($editing)
                        <div class="field"><label>Workspace ID</label><input class="input" value="{{ $tenant->slug }}" disabled><span class="hint">Database: <code>{{ $tenant->database }}</code></span></div>
                    @else
                        <x-field name="slug" label="Workspace ID" hint="Optional. Used to name the database (letters, numbers, - and _)." placeholder="acme" />
                    @endif
                    <x-field name="owner_name" label="Owner name" :value="$tenant->owner_name" required placeholder="Jane Doe" />
                    <x-field name="phone" label="Phone" :value="$tenant->phone" placeholder="+92 300 0000000" />
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div><h3>Login details</h3><p>These are emailed to the tenant.</p></div><x-icon name="key" style="width:20px;color:var(--accent)" /></div>
                <div class="card-body form-grid">
                    <x-field name="email" type="email" label="Login email" :value="$tenant->email" required placeholder="owner@acme.com" />
                    <x-field name="password" type="password" label="Password" id="tenant_password"
                             :hint="$editing ? 'Leave blank to keep the current password.' : 'Leave blank to generate a secure password.'" autocomplete="new-password">
                        <button type="button" class="btn" data-generate="tenant_password" title="Generate"><x-icon name="refresh" /></button>
                    </x-field>
                </div>
            </div>
        </div>

        <div class="grid" style="gap:20px;align-content:start">
            <div class="card">
                <div class="card-head"><div><h3>Subscription</h3><p>Plan decides what the tenant can use.</p></div></div>
                <div class="card-body grid" style="gap:16px">
                    <x-field name="plan_id" label="Plan" :value="$tenant->plan_id" required
                             :options="['' => 'Select a plan'] + $plans->mapWithKeys(fn ($p) => [$p->id => $p->name.' — $'.number_format($p->price, 0).'/'.($p->billing_cycle === 'yearly' ? 'yr' : 'mo')])->all()" />
                    <x-field name="status" label="Status" :value="$tenant->status" required :options="['active' => 'Active', 'suspended' => 'Suspended']" />
                    <x-field name="subscription_starts_at" type="date" label="Starts on" :value="$tenant->subscription_starts_at?->format('Y-m-d')" />
                    <x-field name="subscription_ends_at" type="date" label="Ends on" :value="$tenant->subscription_ends_at?->format('Y-m-d')"
                             hint="Leave blank to use the plan's duration." />
                    @if ($editing)
                        <label class="checkbox"><input type="hidden" name="notify" value="0"><input type="checkbox" name="notify" value="1" checked> Email the tenant about this update</label>
                    @endif
                </div>
            </div>
            <div class="form-actions">
                <a href="{{ $editing ? route('admin.tenants.show', $tenant) : route('admin.tenants.index') }}" class="btn btn-ghost">Cancel</a>
                <button class="btn btn-primary"><x-icon name="{{ $editing ? 'check' : 'sparkles' }}" /> {{ $editing ? 'Save changes' : 'Create tenant' }}</button>
            </div>
        </div>
    </div>
</form>
@endsection
