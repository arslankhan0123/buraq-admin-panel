@extends('layouts.app')
@section('title', $crew->title)
@section('content')
<div class="page-head">
    <div>
        <div class="breadcrumb"><a href="{{ route('admin.crews.index') }}">Crews</a> / <span>{{ $crew->title }}</span></div>
        <h1>{{ $crew->title }}</h1>
        <p>{{ $crew->description ?: 'No description.' }}</p>
    </div>
    <div class="flex gap-2">
        @can('crews.edit')<a href="{{ route('admin.crews.edit', $crew) }}" class="btn"><x-icon name="edit" /> Edit</a>@endcan
    </div>
</div>
<div class="card" style="max-width:860px">
    <div class="card-head"><div><h3>Members</h3><p>{{ $crew->users->count() }} {{ \Illuminate\Support\Str::plural('user', $crew->users->count()) }} in this crew</p></div></div>
    @if ($crew->users->isEmpty())
        <div class="empty"><x-icon name="users" /><h4>No users in this crew</h4></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>User</th><th>Role</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($crew->users as $user)
                <tr>
                    <td><div class="cell-user"><span class="avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span><div><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></div></div></td>
                    <td><span class="badge badge-violet no-dot">{{ $user->roleLabel() }}</span></td>
                    <td><span class="badge {{ $user->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($user->status) }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
