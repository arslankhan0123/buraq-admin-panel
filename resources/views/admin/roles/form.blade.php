@extends('layouts.app')
@php $editing = $role->exists; @endphp
@section('title', $editing ? 'Edit role' : 'Add role')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.roles.index') }}">Roles</a> / <span>{{ $editing ? $role->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit role' : 'Add a role' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="card" style="max-width:640px">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body form-grid">
        <x-field name="name" label="Role name" :value="$role->name" required />
        <x-field name="description" label="Description" :value="$role->description" />
        <div class="span-2 muted sm">A role is a label for a user (for example Supervisor or Accountant). What each person can do is ticked on the user itself, under <strong>Users → Permissions</strong>.</div>
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('admin.roles.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save role' : 'Create role' }}</button>
    </div>
</form>
@endsection
