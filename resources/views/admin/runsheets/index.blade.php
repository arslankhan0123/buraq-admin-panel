@extends('layouts.app')
@section('title', 'Runsheets')
@section('content')
<div class="page-head">
    <div><h1>Runsheets</h1><p>Weekly schedules: the tours at each site, day by day. They repeat every week.</p></div>
    <div class="flex items-center gap-3 wrap">
        @can('runsheets.create')<a href="{{ route('admin.runsheets.create') }}" class="btn btn-primary"><x-icon name="plus" /> Create runsheet</a>@endcan
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search route name"></div>
        <button class="btn">Filter</button>
    </form>
    @if ($runsheets->isEmpty())
        <div class="empty"><x-icon name="calendar" /><h4>No runsheets yet</h4><p>Create a weekly runsheet and add tours under each day.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>ID</th><th>Route name</th><th>Type</th><th>Sites</th><th>Total tours</th><th>Notes</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($runsheets as $r)
                <tr>
                    <td class="muted">{{ $r->id }}</td>
                    <td><strong>{{ $r->name }}</strong></td>
                    <td><span class="badge badge-success no-dot">Recurring</span></td>
                    <td>{{ $r->entries->pluck('site_id')->unique()->count() }}</td>
                    <td><span class="badge badge-violet no-dot">{{ $r->entries_count }}</span></td>
                    <td class="muted">{{ \Illuminate\Support\Str::limit($r->notes, 45) ?: '—' }}</td>
                    <td><div class="actions">
                        @can('runsheets.view')<a href="{{ route('admin.runsheets.show', $r) }}" class="btn btn-sm btn-icon" title="View"><x-icon name="eye" /></a>@endcan
                        @can('runsheets.edit')<a href="{{ route('admin.runsheets.edit', $r) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>@endcan
                        @can('runsheets.delete')
                        <form method="POST" action="{{ route('admin.runsheets.destroy', $r) }}" data-confirm="Delete the runsheet {{ $r->name }}?">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endcan
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $runsheets->links() }}
    @endif
</div>
@endsection
