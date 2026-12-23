@extends('layouts.app')
@php $editing = $crew->exists; $selected = array_map('intval', (array) $selected); @endphp
@section('title', $editing ? 'Edit crew' : 'Add crew')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.crews.index') }}">Crews</a> / <span>{{ $editing ? $crew->title : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit crew' : 'Add a crew' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('admin.crews.update', $crew) : route('admin.crews.store') }}" class="card" style="max-width:860px">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body form-grid">
        <x-field name="title" label="Crew title" :value="$crew->title" required span placeholder="Night patrol team" />
        <x-field name="description" type="textarea" label="Description" :value="$crew->description" span :rows="2" />

        <div class="field span-2">
            <label>Users in this crew <span class="dim" id="crew_count"></span></label>
            <div class="alert-inline" id="crew_msg" style="display:none;color:#f87171;margin-bottom:8px"></div>
            @error('users')<div class="alert-inline" style="color:#f87171;margin-bottom:8px">{{ $message }}</div>@enderror
            <input class="input" id="crew_search" placeholder="Search users…" style="margin-bottom:8px" type="search">
            <div class="crew-pick" id="crew_pick">
                @forelse ($people as $u)
                    @php $other = $taken[$u->id] ?? null; @endphp
                    <label class="crew-opt" data-name="{{ mb_strtolower($u->name.' '.$u->email) }}">
                        <input type="checkbox" name="users[]" value="{{ $u->id }}" data-name-label="{{ $u->name }}" @if ($other) data-crew="{{ $other }}" @endif @checked(in_array($u->id, $selected, true))>
                        <span class="avatar">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                        <span class="grow"><strong>{{ $u->name }}</strong><small class="dim">{{ $u->email }}</small>@if ($other)<span class="badge badge-warning no-dot" title="In {{ $other }}">In {{ $other }}</span>@endif</span>
                    </label>
                @empty
                    <p class="dim" style="padding:12px">No users to choose from yet.</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('admin.crews.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save crew' : 'Add crew' }}</button>
    </div>
</form>
<style>
.crew-pick{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;max-height:380px;overflow-y:auto;padding:2px}
@media(max-width:900px){.crew-pick{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.crew-pick{grid-template-columns:1fr}}
.crew-opt{display:flex;align-items:center;gap:10px;padding:10px 12px;cursor:pointer;border:1px solid var(--border);border-radius:12px;min-width:0}
.crew-opt:hover{background:rgba(255,255,255,.03)}
.crew-opt:has(input:checked){border-color:var(--accent);background:rgba(45,212,191,.07)}
.crew-opt input{width:17px;height:17px;flex:none;accent-color:var(--accent)}
.crew-opt .avatar{flex:none}
.crew-opt .grow{flex:1;min-width:0}
.crew-opt .grow strong,.crew-opt .grow small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.crew-opt .badge{display:inline-flex;max-width:100%;margin-top:4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
</style>
<script>
(function () {
    var boxes = document.querySelectorAll('#crew_pick input[type=checkbox]'), msg = document.getElementById('crew_msg'), count = document.getElementById('crew_count');
    function refresh() { var n = document.querySelectorAll('#crew_pick input:checked').length; count.textContent = n ? '(' + n + ' selected)' : ''; }
    boxes.forEach(function (b) {
        b.addEventListener('change', function () {
            if (b.checked && b.dataset.crew) {
                b.checked = false;
                msg.textContent = b.dataset.nameLabel + ' is already assigned to “' + b.dataset.crew + '”. Remove them from that crew first.';
                msg.style.display = 'block';
            } else { msg.style.display = 'none'; }
            refresh();
        });
    });
    document.getElementById('crew_search').addEventListener('input', function (e) {
        var q = e.target.value.toLowerCase();
        document.querySelectorAll('#crew_pick .crew-opt').forEach(function (r) { r.style.display = r.dataset.name.indexOf(q) === -1 ? 'none' : ''; });
    });
    refresh();
})();
</script>
@endsection
