@extends('layouts.app')
@section('title', $person->name.' · Employee profile')
@section('content')
@php
    $initials = collect(explode(' ', trim($person->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $pct = $profile->completion();
    $meta = array_filter([
        $person->employeeCode(), $profile->primary_trade ?: $profile->job_position, $profile->trade_level,
        implode(', ', array_filter([$profile->city, $profile->province])),
    ]);
    $tabUrl = fn (string $t, array $q = []) => route('admin.users.profile', ['user' => $person, 'tab' => $t] + $q);
    $saveUrl = route('admin.users.profile.save', [$person, $tab]);
@endphp
<div class="page-head">
    <div><h1>Update personnel</h1></div>
    <div class="breadcrumb"><a href="{{ route('admin.dashboard') }}">Dashboard</a> / <a href="{{ route('admin.users.index') }}">Users</a> / <span>Edit profile</span></div>
</div>

<div class="card pp-head">
    <span class="pp-avatar">{{ $initials }}</span>
    <div class="pp-who">
        <h2>{{ $person->name }} <span class="badge {{ $person->isActive() ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($person->status) }}</span></h2>
        <p>@foreach ($meta as $m)<span>{{ $m }}</span>@endforeach</p>
    </div>
    <div class="pp-done" title="Share of the key details that are filled in"><small>Profile {{ $pct }}% complete</small><div class="pp-bar"><i style="width:{{ $pct }}%"></i></div></div>
    @if ($tab === 'overview' && auth()->user()->can('shifts.view') && auth()->user()->can('crews.view'))
        <a href="{{ route('admin.crews.index', $o['crew'] ? ['shifts' => $o['crew']->id] : []) }}" class="btn btn-primary"><x-icon name="calendar" /> Assign shift</a>
    @endif
</div>

<nav class="pp-tabs" aria-label="Profile sections">
    @foreach ($tabs as $key => $t)
        <a href="{{ $tabUrl($key) }}" class="{{ $key === $tab ? 'active' : '' }}" @if ($key === $tab) aria-current="page" @endif><x-icon :name="$t['icon']" /> {{ $t['label'] }}</a>
    @endforeach
</nav>

@include('admin.employees.tabs.'.$tab)

<script>
(function () {
    // On a phone the tabs scroll sideways: bring the open one into view.
    var bar = document.querySelector('.pp-tabs'), on = bar.querySelector('.active');
    if (on) bar.scrollLeft = on.offsetLeft - bar.offsetLeft - 40;

    // Dialogs: a button with data-dialog opens the <dialog> with that id; data-action sets where its form posts to.
    document.addEventListener('click', function (e) {
        var open = e.target.closest('[data-dialog]');
        if (open) {
            var d = document.getElementById(open.dataset.dialog);
            if (open.dataset.action) d.querySelector('form').action = open.dataset.action;
            if (open.dataset.title) d.querySelector('[data-dialog-title]').textContent = open.dataset.title;
            d.showModal();
        }
        if (e.target.closest('[data-dialog-close]') || e.target.tagName === 'DIALOG') e.target.closest('dialog').close();
    });
    document.querySelectorAll('dialog[data-open]').forEach(function (d) { d.showModal(); });

    // Tag input: Enter or a comma adds what was typed, × (or Backspace in the empty box) removes.
    document.querySelectorAll('[data-tags]').forEach(function (box) {
        var name = box.dataset.tags, input = box.querySelector('input[type=text]');
        function add() {
            input.value.split(',').forEach(function (raw) {
                var v = raw.trim();
                var has = Array.prototype.some.call(box.querySelectorAll('.tag input'), function (i) { return i.value.toLowerCase() === v.toLowerCase(); });
                if (!v || has) return;
                var tag = document.createElement('span'); tag.className = 'tag'; tag.textContent = v;
                var b = document.createElement('button'); b.type = 'button'; b.textContent = '×'; b.setAttribute('aria-label', 'Remove ' + v);
                var h = document.createElement('input'); h.type = 'hidden'; h.name = name + '[]'; h.value = v;
                var formId = box.querySelector('input[type=hidden]').getAttribute('form'); if (formId) h.setAttribute('form', formId);
                tag.appendChild(b); tag.appendChild(h); box.insertBefore(tag, input);
            });
            input.value = '';
        }
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(); }
            if (e.key === 'Backspace' && !input.value) { var t = box.querySelectorAll('.tag'); if (t.length) t[t.length - 1].remove(); }
        });
        input.addEventListener('blur', add);
        box.addEventListener('click', function (e) { if (e.target.closest('.tag button')) e.target.closest('.tag').remove(); else input.focus(); });
    });

    // An invalid field inside a closed group would stop the form without a message: open the group.
    document.addEventListener('invalid', function (e) { var d = e.target.closest('details'); if (d) d.open = true; }, true);
    document.querySelectorAll('details .error').forEach(function (e) { e.closest('details').open = true; });
})();
</script>
@endsection
