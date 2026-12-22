@extends('layouts.app')
@section('title', 'Roles')
@section('content')
<div class="page-head">
    <div><h1>Roles</h1><p>A role is a label for a user. Each user's permissions are set on the user itself.</p></div>
    <div class="flex items-center gap-3 wrap">
        @can('roles.create')<a href="{{ route('admin.roles.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add role</a>@endcan
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search roles"></div>
        <button class="btn">Search</button>
    </form>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Role</th><th>Users</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($roles as $role)
                @php $manageable = ! $role->is_system; @endphp
                <tr>
                    <td>
                        <strong>{{ $role->name }}</strong>
                        @if ($role->is_system)<span class="badge badge-warning no-dot" style="margin-left:6px">System</span>@endif
                        <small class="dim" style="display:block">{{ $role->description ?: $role->slug }}</small>
                    </td>
                    <td><a href="{{ route('admin.users.index', ['role' => $role->slug]) }}">{{ $role->users_count }}</a></td>
                    <td><div class="actions">
                        @can('roles.edit')@if ($manageable)<a href="{{ route('admin.roles.edit', $role) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>@endif @endcan
                        @can('roles.delete')@if ($manageable)
                        <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" data-confirm="Delete the role {{ $role->name }}?">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endif @endcan
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $roles->links() }}
</div>
@endsection
