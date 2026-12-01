@extends('layouts.app')
@section('title', 'Sites')
@section('content')
<div class="page-head">
    <div><h1>Sites</h1><p>Locations that belong to your companies.</p></div>
    <div class="flex items-center gap-3 wrap">
        @include('partials.limit-meter', ['label' => 'Sites'])
        @if ($ctx->can('manage-records'))<a href="{{ route('tenant.sites.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add site</a>@endif
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search name, code or city"></div>
        <select name="company" class="select" style="max-width:220px">
            <option value="">All companies</option>
            @foreach ($companies as $c)<option value="{{ $c->id }}" @selected((int) request('company') === $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        <button class="btn">Filter</button>
    </form>
    @if ($sites->isEmpty())
        <div class="empty"><x-icon name="site" /><h4>No sites yet</h4><p>Add a site and link it to one of your companies.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Site</th><th>Company</th><th>Location</th><th>Contact</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($sites as $site)
                <tr>
                    <td><strong>{{ $site->name }}</strong> @if ($site->code)<div><code class="dim">#{{ $site->code }}</code></div>@endif</td>
                    <td><a href="{{ route('tenant.companies.show', $site->company_id) }}">{{ $site->company?->name }}</a></td>
                    <td class="muted">{{ collect([$site->address, $site->city])->filter()->implode(', ') ?: '—' }}</td>
                    <td>{{ $site->contact_person ?: '—' }}<div class="dim sm">{{ $site->contact_phone }}</div></td>
                    <td><span class="badge {{ $site->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($site->status) }}</span></td>
                    <td><div class="actions">
                        @if ($ctx->can('manage-records'))
                        <a href="{{ route('tenant.sites.edit', $site) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>
                        <form method="POST" action="{{ route('tenant.sites.destroy', $site) }}" data-confirm="Delete {{ $site->name }}?">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $sites->links() }}
    @endif
</div>
@endsection
