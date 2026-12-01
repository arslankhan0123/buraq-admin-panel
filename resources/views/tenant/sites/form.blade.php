@extends('layouts.app')
@php $editing = $site->exists; @endphp
@section('title', $editing ? 'Edit site' : 'Add site')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('tenant.sites.index') }}">Sites</a> / <span>{{ $editing ? $site->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit site' : 'Add a site' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('tenant.sites.update', $site) : route('tenant.sites.store') }}" class="card" style="max-width:860px">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body form-grid">
        <x-field name="company_id" label="Company" :value="$site->company_id" required span
                 :options="['' => 'Select a company'] + $companies->pluck('name', 'id')->all()" />
        <x-field name="name" label="Site name" :value="$site->name" required />
        <x-field name="code" label="Site code" :value="$site->code" placeholder="LHR-01" />
        <x-field name="address" label="Address" :value="$site->address" span />
        <x-field name="city" label="City" :value="$site->city" />
        <x-field name="status" label="Status" :value="$site->status" :options="['active' => 'Active', 'inactive' => 'Inactive']" required />
        <x-field name="contact_person" label="Contact person" :value="$site->contact_person" />
        <x-field name="contact_phone" label="Contact phone" :value="$site->contact_phone" />
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('tenant.sites.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save site' : 'Add site' }}</button>
    </div>
</form>
@endsection
