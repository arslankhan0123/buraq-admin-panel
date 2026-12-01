@extends('layouts.app')
@section('title', 'My profile')
@section('content')
<div class="page-head"><div><h1>My profile</h1><p>Manage your master admin account.</p></div></div>
@include('partials.profile-forms', [
    'profileAction' => route('admin.profile.update'),
    'passwordAction' => route('admin.profile.password'),
    'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
    'roleLabel' => 'Master Admin',
])
@endsection
