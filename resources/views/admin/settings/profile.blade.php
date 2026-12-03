@extends('layouts.app')
@section('title', 'Settings')
@section('content')
<div class="page-head"><div><h1>Settings</h1><p>Manage your profile and application settings.</p></div></div>
@include('admin.settings._tabs')
@include('partials.profile-forms', [
    'profileAction' => route('admin.settings.profile.update'),
    'passwordAction' => route('admin.settings.password'),
    'name' => auth()->user()->name, 'email' => auth()->user()->email, 'phone' => auth()->user()->phone,
    'roleLabel' => auth()->user()->roleLabel(),
])
@endsection
