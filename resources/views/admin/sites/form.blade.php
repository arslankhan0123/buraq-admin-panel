@extends('layouts.app')
@php $editing = $site->exists; @endphp
@section('title', $editing ? 'Edit site' : 'Add site')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.sites.index') }}">Sites</a> / <span>{{ $editing ? $site->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit site' : 'Add a site' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('admin.sites.update', $site) : route('admin.sites.store') }}" class="card">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body form-grid wide">
        <x-field name="company_id" label="Company" :value="$site->company_id" required span
                 :options="['' => 'Select a company'] + $companies->pluck('name', 'id')->all()" />
        <x-field name="name" label="Site name" :value="$site->name" required />
        <x-field name="code" label="Site code" :value="$site->code" placeholder="LHR-01" />
        <x-field name="status" label="Status" :value="$site->status" :options="['active' => 'Active', 'inactive' => 'Inactive']" required />
        <x-field name="address" label="Address" :value="$site->address" span />
        <x-field name="city" label="City" :value="$site->city" />
        <x-field name="latitude" label="Latitude" type="number" step="any" min="-90" max="90" :value="$site->latitude" placeholder="24.8607343" hint="Used to check that staff clock in and out within {{ \App\Support\ShiftClock::SITE_RADIUS_METERS }} m of the site." />
        <x-field name="longitude" label="Longitude" type="number" step="any" min="-180" max="180" :value="$site->longitude" placeholder="67.0011364" />
        <x-field name="contact_person" label="Contact person" :value="$site->contact_person" />
        <x-field name="contact_phone" label="Contact phone" :value="$site->contact_phone" />
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('admin.sites.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save site' : 'Add site' }}</button>
    </div>
</form>
@endsection
