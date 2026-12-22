@extends('layouts.app')
@php
    $editing = $user->exists;
    $me = auth()->user();
    $roles = \App\Models\User::ROLES;
    if (! $me->isMasterAdmin()) { unset($roles['master_admin']); }
    if (! $me->isAdmin()) { unset($roles['admin']); }
    $granted = old('permissions', $user->permissions ?? \App\Models\User::ROLE_PRESETS[$user->role] ?? []);
    $currentRole = old('role', $user->role);
@endphp
@section('title', $editing ? 'Edit user' : 'Add user')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.users.index') }}">Users</a> / <span>{{ $editing ? $user->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit user' : 'Add a user' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}" class="card" style="max-width:860px" id="user-form">
    @csrf @if ($editing) @method('PUT') @endif

    <div class="card-body" style="padding-bottom:0">
        <div class="tabs" style="margin-bottom:0">
            <a href="#details" data-tab="details" class="active">Details</a>
            <a href="#permissions" data-tab="permissions" id="permissions-tab" style="display:none">Permissions</a>
        </div>
    </div>

    <div data-panel="details">
        <div class="card-body form-grid">
            <x-field name="name" label="Full name" :value="$user->name" required />
            <x-field name="email" type="email" label="Email (login)" :value="$user->email" required />
            <x-field name="phone" label="Phone" :value="$user->phone" />
            <x-field name="role" label="Role" :value="$user->role" :options="$roles" required
                     hint="Admin: full access. Manager / Staff: only what you allow in the Permissions tab." />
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
    </div>

    <div data-panel="permissions" style="display:none">
        <div class="card-body">
            <p class="muted sm" style="margin:0 0 14px">Tick what this user may do. A user with no permissions cannot sign in to the admin panel (they can still use the mobile app).</p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Module</th><th>Permissions</th></tr></thead>
                    <tbody>
                    @foreach (\App\Models\User::MODULES as $module => $def)
                        <tr>
                            <td><strong>{{ $def['label'] }}</strong></td>
                            <td>
                                <div class="flex gap-3 wrap">
                                    @foreach ($def['actions'] as $action => $label)
                                        <label class="checkbox">
                                            <input type="checkbox" name="permissions[]" value="{{ $module }}.{{ $action }}" data-perm
                                                   @checked(in_array("{$module}.{$action}", $granted, true))> {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex gap-2 mt-2">
                <button type="button" class="btn btn-sm" data-perm-all="1">Select all</button>
                <button type="button" class="btn btn-sm" data-perm-all="0">Clear</button>
            </div>
            @error('permissions')<span class="error">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save user' : 'Create user' }}</button>
    </div>
</form>

<script>
(function () {
    var presets = @json(\App\Models\User::ROLE_PRESETS);
    var form = document.getElementById('user-form');
    var role = document.getElementById('f_role');
    var tab = document.getElementById('permissions-tab');
    var boxes = form.querySelectorAll('[data-perm]');

    function show(name) {
        form.querySelectorAll('[data-panel]').forEach(function (p) { p.style.display = p.dataset.panel === name ? '' : 'none'; });
        form.querySelectorAll('[data-tab]').forEach(function (t) { t.classList.toggle('active', t.dataset.tab === name); });
    }
    function sync() {
        var needsPerms = ['master_admin', 'admin'].indexOf(role.value) === -1;
        tab.style.display = needsPerms ? '' : 'none';
        if (!needsPerms) show('details');
    }
    form.querySelectorAll('[data-tab]').forEach(function (t) {
        t.addEventListener('click', function (e) { e.preventDefault(); show(t.dataset.tab); });
    });
    form.querySelectorAll('[data-perm-all]').forEach(function (b) {
        b.addEventListener('click', function () { boxes.forEach(function (c) { c.checked = b.dataset.permAll === '1'; }); });
    });
    // Granting an action also ticks "view" of that module.
    boxes.forEach(function (c) {
        c.addEventListener('change', function () {
            var module = c.value.split('.')[0], view = form.querySelector('[value="' + module + '.view"]');
            if (c.checked && view) view.checked = true;
            if (!c.checked && c.value === module + '.view') {
                boxes.forEach(function (o) { if (o.value.indexOf(module + '.') === 0) o.checked = false; });
            }
        });
    });
    // Picking a different role loads that role's suggested permissions.
    role.addEventListener('change', function () {
        var set = presets[role.value];
        if (set) boxes.forEach(function (c) { c.checked = set.indexOf(c.value) !== -1; });
        sync();
    });
    sync();
})();
</script>
@endsection
