@extends('layouts.app')
@section('title', 'Settings')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>Manage your profile and workspace settings.</p></div></div>
@include('tenant.settings._tabs')
@include('partials.profile-forms', array_merge([
    'profileAction' => route('tenant.settings.profile.update'),
    'passwordAction' => route('tenant.settings.password'),
    'name' => $ctx->name(), 'email' => $ctx->email(), 'phone' => $ctx->actor->phone,
    'roleLabel' => $ctx->roleLabel().' · '.$ctx->tenant->name,
], $ctx->isOwner() ? ['organization' => $ctx->tenant->name] : []))
@endsection
