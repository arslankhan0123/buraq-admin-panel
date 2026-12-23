@extends('layouts.app')
@section('title', 'Users')
@section('content')
<div class="page-head">
    <div><h1>Users</h1><p>People who can sign in to the panel and the mobile app.</p></div>
    <div class="flex items-center gap-3 wrap">
        @can('users.create')<a href="{{ route('admin.users.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add user</a>@endcan
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search name or email"></div>
        <select name="role" class="select" style="max-width:170px">
            <option value="">All roles</option>
            @foreach (collect(\App\Models\Role::options())->except(\App\Models\Role::MASTER) as $k => $v)
                <option value="{{ $k }}" @selected(request('role') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <button class="btn">Filter</button>
    </form>
    @if ($users->isEmpty())
        <div class="empty"><x-icon name="users" /><h4>No users yet</h4><p>Add your team members and they will get their login by email.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>User</th><th>Role</th><th>Status</th><th>Last login</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($users as $user)
                <tr>
                    <td><div class="cell-user"><span class="avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span><div><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></div></div></td>
                    <td><span class="badge {{ $user->isMasterAdmin() ? 'badge-warning' : 'badge-violet' }} no-dot">{{ $user->roleLabel() }}</span>@if (! $user->hasPanelAccess())<div class="dim sm">App only</div>@endif</td>
                    <td><span class="badge {{ $user->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($user->status) }}</span></td>
                    <td class="muted">{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                    <td><div class="actions">
                        @can('users.profile')@unless ($user->isMasterAdmin())<a href="{{ route('admin.users.profile', $user) }}" class="btn btn-sm btn-icon" title="Employee profile" aria-label="Employee profile"><x-icon name="user" /></a>@endunless @endcan
                        @can('users.edit')@if ($user->canBeManagedBy(auth()->user()))<a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>@endif @endcan
                        @if (! $user->is(auth()->user()) && auth()->user()->can('users.delete') && $user->canBeManagedBy(auth()->user()))
                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" data-confirm="Delete {{ $user->name }}?">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
    @endif
</div>
@endsection
