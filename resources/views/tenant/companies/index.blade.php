@extends('layouts.app')
@section('title', 'Companies')
@section('content')
<div class="page-head">
    <div><h1>Companies</h1><p>Companies in your workspace and their sites.</p></div>
    <div class="flex items-center gap-3 wrap">
        @include('partials.limit-meter', ['label' => 'Companies'])
        @if ($ctx->can('manage-records'))<a href="{{ route('tenant.companies.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add company</a>@endif
    </div>
</div>
<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search name or city"></div>
        <button class="btn">Search</button>
    </form>
    @if ($companies->isEmpty())
        <div class="empty"><x-icon name="company" /><h4>No companies yet</h4><p>Add your first company, then add its sites.</p></div>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Company</th><th>Contact</th><th>Location</th><th>Sites</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @foreach ($companies as $company)
                <tr>
                    <td><div class="cell-user"><span class="avatar" style="border-radius:10px">{{ mb_strtoupper(mb_substr($company->name, 0, 2)) }}</span>
                        <div><strong><a href="{{ route('tenant.companies.show', $company) }}">{{ $company->name }}</a></strong><small>{{ $company->registration_no ?: 'No reg. no.' }}</small></div></div></td>
                    <td><div>{{ $company->email ?: '—' }}</div><small class="dim">{{ $company->phone }}</small></td>
                    <td class="muted">{{ collect([$company->city, $company->country])->filter()->implode(', ') ?: '—' }}</td>
                    <td><span class="badge badge-info no-dot">{{ $company->sites_count }}</span></td>
                    <td><span class="badge {{ $company->status === 'active' ? 'badge-success' : 'badge-muted' }}">{{ ucfirst($company->status) }}</span></td>
                    <td><div class="actions">
                        <a href="{{ route('tenant.companies.show', $company) }}" class="btn btn-sm btn-icon" title="View"><x-icon name="eye" /></a>
                        @if ($ctx->can('manage-records'))
                        <a href="{{ route('tenant.companies.edit', $company) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>
                        <form method="POST" action="{{ route('tenant.companies.destroy', $company) }}" data-confirm="Delete {{ $company->name }} and all its sites?">
                            @csrf @method('DELETE') <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                        </form>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $companies->links() }}
    @endif
</div>
@endsection
