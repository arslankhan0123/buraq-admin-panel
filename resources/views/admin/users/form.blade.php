@extends('layouts.app')
@php
    $editing = $user->exists;
    $me = auth()->user();
    $roles = $me->assignableRoles();
    // Keep the user's current role selectable even if this editor could not hand it out.
    if ($editing && $user->role && ! isset($roles[$user->role])) { $roles[$user->role] = $user->roleLabel(); }
    $granted = old('permissions', $user->permissions ?? []);
    $mine = $me->permissionKeys(); // nobody can tick a permission they do not have themselves
@endphp
@section('title', $editing ? 'Edit user' : 'Add user')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.users.index') }}">Users</a> / <span>{{ $editing ? $user->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit user' : 'Add a user' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}" class="card" id="user-form">
    @csrf @if ($editing) @method('PUT') @endif

    <div class="card-body" style="padding-bottom:0">
        <div class="tabs" style="margin-bottom:0">
            <a href="#details" data-tab="details" class="active">Details</a>
            <a href="#permissions" data-tab="permissions" id="permissions-tab" style="display:none">Permissions</a>
        </div>
    </div>

    <div data-panel="details">
        <div class="card-body form-grid wide">
            <x-field name="name" label="Full name" :value="$user->name" required />
            <x-field name="email" type="email" label="Email (login)" :value="$user->email" required />
            <x-field name="phone" label="Phone" :value="$user->phone" />
            <x-field name="role" label="Role" :value="$user->role" :options="$roles" required
                     hint="The role is a label. What this user can do is set in the Permissions tab (not for master admins, who can do everything)." />
            <x-field name="status" label="Status" :value="$user->status" :options="['active' => 'Active', 'inactive' => 'Inactive']" required />
            <x-field name="password" type="password" id="user_password" label="Password" autocomplete="new-password"
                     :hint="$editing ? 'Leave blank to keep the current password.' : 'Leave blank to generate one.'">
                <button type="button" class="btn" data-generate="user_password" title="Generate"><x-icon name="refresh" /></button>
            </x-field>
            <div class="span-2">
                <input type="hidden" name="send_email" value="0">
                <label class="checkbox"><input type="checkbox" name="send_email" value="1" @checked(! $editing)> Email the login details to this user</label>
            </div>
            @if (count($roles) <= 1 && $me->can('roles.create'))
                <div class="span-2 muted sm">No roles to choose from yet. <a href="{{ route('admin.roles.create') }}">Create a role</a> first.</div>
            @endif
        </div>
    </div>

    <div data-panel="permissions" style="display:none">
        <div class="card-body">
            <div class="perm-top">
                <p class="muted sm" style="margin:0">Tick what this user may do in the admin panel. With nothing ticked the user cannot sign in to the panel (the mobile app still works, it has no permissions).</p>
                <div class="perm-tools">
                    <span class="badge badge-violet no-dot" id="perm-total">0 selected</span>
                    <button type="button" class="btn btn-sm" data-perm-all="1">Select all</button>
                    <button type="button" class="btn btn-sm" data-perm-all="0">Clear</button>
                </div>
            </div>
            @php $icons = ['users' => 'users', 'companies' => 'company', 'sites' => 'site', 'locations' => 'navigation', 'forms' => 'layers', 'reports' => 'trend', 'roles' => 'shield', 'settings' => 'mail']; @endphp
            <div class="perm-grid">
                @foreach (\App\Models\User::MODULES as $module => $def)
                    <div class="perm-card" data-module="{{ $module }}">
                        <div class="perm-head">
                            <span class="perm-ico"><x-icon :name="$icons[$module] ?? 'key'" /></span>
                            <strong>{{ $def['label'] }}</strong>
                            <span class="perm-count" data-count></span>
                            <button type="button" class="perm-all" data-module-all>All</button>
                        </div>
                        <div class="perm-actions">
                            @foreach ($def['actions'] as $action => $label)
                                @php $key = "{$module}.{$action}"; $can = in_array($key, $mine, true); @endphp
                                <label class="chip-check {{ $can ? '' : 'is-disabled' }}" @unless ($can) title="You do not have this permission yourself" @endunless>
                                    <input type="checkbox" name="permissions[]" value="{{ $key }}" data-perm
                                           @checked(in_array($key, $granted, true)) @disabled(! $can)> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        @if ($module === 'shifts')
                            @php
                                $mineW = $me->shiftWeeks();
                                $steps = [0 => 'Not allowed', 1 => '1 week', 2 => '2 weeks', 3 => '3 weeks', 4 => '4 weeks', 8 => '8 weeks', 12 => '12 weeks', 26 => '26 weeks', 52 => '52 weeks'];
                            @endphp
                            <div class="perm-weeks">
                                @foreach (['prev' => 'Previous weeks', 'next' => 'Next weeks'] as $k => $lab)
                                    @php
                                        $now = old("shift_weeks.{$k}", $user->shift_weeks[$k] ?? '');
                                        $max = $mineW[$k];
                                    @endphp
                                    <div>
                                        <label for="weeks_{{ $k }}"><x-icon name="calendar" /> {{ $lab }}</label>
                                        <select id="weeks_{{ $k }}" class="select" name="shift_weeks[{{ $k }}]">
                                            @foreach ($steps as $n => $l)
                                                @continue($max !== null && $n > $max)
                                                <option value="{{ $n }}" @selected((string) $now === (string) $n)>{{ $l }}</option>
                                            @endforeach
                                            @if ($max === null)<option value="" @selected($now === '' || $now === null)>Unlimited</option>@endif
                                        </select>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        @if (isset(\App\Models\User::DATA_SCOPES[$module]))
                            @php
                                $scopeNow = old("data_scope.{$module}", $user->data_scope[$module] ?? 'all');
                                $locked = $me->ownsOnly($module); // someone limited to their own data cannot give more
                            @endphp
                            <div class="perm-scope">
                                <label for="scope_{{ $module }}"><x-icon name="eye" /> Data access</label>
                                <select id="scope_{{ $module }}" class="select" name="data_scope[{{ $module }}]" @disabled($locked)>
                                    @foreach (\App\Models\User::DATA_SCOPES[$module] as $v => $l)
                                        <option value="{{ $v }}" @selected(($locked ? 'own' : $scopeNow) === $v)>{{ $l }}</option>
                                    @endforeach
                                </select>
                                @if ($locked)<input type="hidden" name="data_scope[{{ $module }}]" value="own">@endif
                            </div>
                        @endif
                    </div>
                @endforeach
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
    var form = document.getElementById('user-form');
    var role = document.getElementById('f_role');
    var tab = document.getElementById('permissions-tab');
    var boxes = form.querySelectorAll('[data-perm]');

    function show(name) {
        form.querySelectorAll('[data-panel]').forEach(function (p) { p.style.display = p.dataset.panel === name ? '' : 'none'; });
        form.querySelectorAll('[data-tab]').forEach(function (t) { t.classList.toggle('active', t.dataset.tab === name); });
    }
    // A master admin can do everything, so there is nothing to tick.
    function sync() {
        var needsPerms = role.value !== 'master_admin';
        tab.style.display = needsPerms ? '' : 'none';
        if (!needsPerms) show('details');
    }
    form.querySelectorAll('[data-tab]').forEach(function (t) {
        t.addEventListener('click', function (e) { e.preventDefault(); show(t.dataset.tab); });
    });
    var total = document.getElementById('perm-total');
    function recount() {
        var all = 0;
        form.querySelectorAll('[data-module]').forEach(function (card) {
            var inputs = card.querySelectorAll('[data-perm]'), on = card.querySelectorAll('[data-perm]:checked').length;
            card.querySelector('[data-count]').textContent = on + '/' + inputs.length;
            card.classList.toggle('is-on', on > 0);
            all += on;
        });
        total.textContent = all + ' selected';
    }
    form.querySelectorAll('[data-perm-all]').forEach(function (b) {
        b.addEventListener('click', function () { boxes.forEach(function (c) { if (!c.disabled) c.checked = b.dataset.permAll === '1'; }); recount(); });
    });
    // "All" on a module card ticks everything in it, or clears it when it is already all ticked.
    form.querySelectorAll('[data-module-all]').forEach(function (b) {
        b.addEventListener('click', function () {
            var inputs = Array.prototype.filter.call(b.closest('[data-module]').querySelectorAll('[data-perm]'), function (c) { return !c.disabled; });
            var every = inputs.length && inputs.every(function (c) { return c.checked; });
            inputs.forEach(function (c) { c.checked = !every; });
            recount();
        });
    });
    // Granting an action also ticks "view" of that module.
    boxes.forEach(function (c) {
        c.addEventListener('change', function () {
            var module = c.value.split('.')[0], view = form.querySelector('[value="' + module + '.view"]');
            if (c.checked && view && !view.disabled) view.checked = true;
            if (!c.checked && c.value === module + '.view') {
                boxes.forEach(function (o) { if (o.value.indexOf(module + '.') === 0) o.checked = false; });
            }
            recount();
        });
    });
    role.addEventListener('change', sync);
    sync();
    recount();
})();
</script>
@endsection
