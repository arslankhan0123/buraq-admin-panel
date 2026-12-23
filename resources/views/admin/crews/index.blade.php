@extends('layouts.app')
@section('title', 'Crews')
@section('content')
<div class="page-head">
    <div><h1>Crews</h1><p>Groups of users. A user can be in one crew only.</p></div>
    <div class="flex items-center gap-3 wrap">
        @can('crews.create')<a href="{{ route('admin.crews.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add crew</a>@endcan
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search crew title"></div>
        <button class="btn">Filter</button>
    </form>
    @if ($crews->isEmpty())
        <div class="empty"><x-icon name="users" /><h4>No crews yet</h4><p>Create a crew and choose which users belong to it.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Crew</th><th>Members</th><th>Created</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($crews as $crew)
                <tr>
                    <td><strong>{{ $crew->title }}</strong>@if ($crew->description)<div class="dim sm">{{ \Illuminate\Support\Str::limit($crew->description, 70) }}</div>@endif</td>
                    <td>
                        <span class="badge badge-violet no-dot">{{ $crew->users_count }} {{ \Illuminate\Support\Str::plural('user', $crew->users_count) }}</span>
                        @if ($crew->users->isNotEmpty())<div class="dim sm">{{ $crew->users->pluck('name')->implode(', ') }}@if ($crew->users_count > $crew->users->count()) +{{ $crew->users_count - $crew->users->count() }} more @endif</div>@endif
                    </td>
                    <td class="muted">{{ $crew->created_at->format('d M Y') }}</td>
                    <td><div class="actions">
                        @can('crews.view')<a href="{{ route('admin.crews.show', $crew) }}" class="btn btn-sm btn-icon" title="View"><x-icon name="eye" /></a>@endcan
                        @can('crews.edit')<a href="{{ route('admin.crews.edit', $crew) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>@endcan
                        @can('crews.delete')
                        <form method="POST" action="{{ route('admin.crews.destroy', $crew) }}" data-confirm="Delete the crew {{ $crew->title }}? Its users stay, they just leave the crew.">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endcan
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $crews->links() }}
    @endif
</div>
@endsection
