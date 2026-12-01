@extends('layouts.app')
@php
    $editing = $user->exists;
    $roles = $ctx->tenant->hasFeature('user_roles') ? \App\Models\TenantScoped\TenantUser::ROLES : ['staff' => 'Staff'];
@endphp
@section('title', $editing ? 'Edit user' : 'Add user')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('tenant.users.index') }}">Users</a> / <span>{{ $editing ? $user->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit user' : 'Add a user' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('tenant.users.update', $user) : route('tenant.users.store') }}" class="card" style="max-width:860px">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body form-grid">
        <x-field name="name" label="Full name" :value="$user->name" required />
        <x-field name="email" type="email" label="Email (login)" :value="$user->email" required />
        <x-field name="phone" label="Phone" :value="$user->phone" />
        <x-field name="role" label="Role" :value="$user->role" :options="$roles" required
                 hint="Admin: everything · Manager: companies & sites · Staff: view only" />
        <x-field name="status" label="Status" :value="$user->status" :options="['active' => 'Active', 'inactive' => 'Inactive']" required />
        <x-field name="password" type="password" id="user_password" label="Password" autocomplete="new-password"
                 :hint="$editing ? 'Leave blank to keep the current password.' : 'Leave blank to generate one.'">
            <button type="button" class="btn" data-generate="user_password" title="Generate"><x-icon name="refresh" /></button>
        </x-field>
        <div class="span-2">
            <input type="hidden" name="send_email" value="0">
            <label class="checkbox"><input type="checkbox" name="send_email" value="1" @checked(! $editing)> Email the login details to this user</label>
        </div>
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('tenant.users.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save user' : 'Create user' }}</button>
    </div>
</form>
@endsection
