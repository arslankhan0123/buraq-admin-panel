@extends('layouts.app')
@php $editing = $company->exists; @endphp
@section('title', $editing ? 'Edit company' : 'Add company')
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('tenant.companies.index') }}">Companies</a> / <span>{{ $editing ? $company->name : 'New' }}</span></div>
        <h1>{{ $editing ? 'Edit company' : 'Add a company' }}</h1>
    </div>
</div>
<form method="POST" action="{{ $editing ? route('tenant.companies.update', $company) : route('tenant.companies.store') }}" class="card" style="max-width:860px">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body form-grid">
        <x-field name="name" label="Company name" :value="$company->name" required span />
        <x-field name="email" type="email" label="Email" :value="$company->email" />
        <x-field name="phone" label="Phone" :value="$company->phone" />
        <x-field name="registration_no" label="Registration / NTN no." :value="$company->registration_no" />
        <x-field name="status" label="Status" :value="$company->status" :options="['active' => 'Active', 'inactive' => 'Inactive']" required />
        <x-field name="address" label="Address" :value="$company->address" span />
        <x-field name="city" label="City" :value="$company->city" />
        <x-field name="country" label="Country" :value="$company->country" />
    </div>
    <div class="card-body form-actions" style="border-top:1px solid var(--border)">
        <a href="{{ route('tenant.companies.index') }}" class="btn btn-ghost">Cancel</a>
        <button class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Save company' : 'Add company' }}</button>
    </div>
</form>
@endsection
