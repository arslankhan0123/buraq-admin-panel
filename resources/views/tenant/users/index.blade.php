@extends('layouts.app')
@section('title', 'Users')
@section('content')
<div class="page-head">
    <div><h1>Users</h1><p>People who can sign in to the {{ $ctx->tenant->name }} workspace.</p></div>
    <div class="flex items-center gap-3 wrap">
        @include('partials.limit-meter', ['label' => 'Users'])
        <a href="{{ route('tenant.users.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add user</a>
    </div>
</div>
@unless ($ctx->tenant->hasFeature('staff_login'))
    <div class="alert alert-info"><x-icon name="info" /><span>Your plan does not include user logins. You can keep user records, but they cannot sign in until you upgrade.</span></div>
@endunless
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search name or email"></div>
        <select name="role" class="select" style="max-width:170px">
            <option value="">All roles</option>
            @foreach (\App\Models\TenantScoped\TenantUser::ROLES as $k => $v)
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
                    <td><span class="badge badge-violet no-dot">{{ \App\Models\TenantScoped\TenantUser::ROLES[$user->role] ?? $user->role }}</span></td>
                    <td><span class="badge {{ $user->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($user->status) }}</span></td>
                    <td class="muted">{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                    <td><div class="actions">
                        <a href="{{ route('tenant.users.edit', $user) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>
                        @if (! ($ctx->actor instanceof \App\Models\TenantScoped\TenantUser && $ctx->actor->is($user)))
                        <form method="POST" action="{{ route('tenant.users.destroy', $user) }}" data-confirm="Delete {{ $user->name }}?">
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
