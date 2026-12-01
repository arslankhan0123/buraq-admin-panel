@if ($tenants->isEmpty())
    <div class="empty">
        <x-icon name="tenants" />
        <h4>No tenants yet</h4>
        <p>Create your first tenant to provision its database.</p>
        <a href="{{ route('admin.tenants.create') }}" class="btn btn-primary mt-2"><x-icon name="plus" /> New tenant</a>
    </div>
@else
<div class="table-wrap">
<table class="table">
    <thead>
        <tr>
            <th>Tenant</th>
            <th>Plan</th>
            <th>Status</th>
            <th>Subscription ends</th>
            @unless ($compact ?? false)<th>Database</th>@endunless
            <th class="text-right">Actions</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($tenants as $tenant)
        <tr>
            <td>
                <div class="cell-user">
                    <span class="avatar">{{ mb_strtoupper(mb_substr($tenant->name, 0, 2)) }}</span>
                    <div><strong><a href="{{ route('admin.tenants.show', $tenant) }}">{{ $tenant->name }}</a></strong><small>{{ $tenant->email }}</small></div>
                </div>
            </td>
            <td>@if ($tenant->plan)<span class="badge badge-violet no-dot">{{ $tenant->plan->name }}</span>@else <span class="dim">—</span> @endif</td>
            <td>@include('admin.tenants._status')</td>
            <td>
                @if ($tenant->subscription_ends_at)
                    {{ $tenant->subscription_ends_at->format('d M Y') }}
                    <div class="dim sm">{{ $tenant->subscription_ends_at->diffForHumans() }}</div>
                @else
                    <span class="dim">No expiry</span>
                @endif
            </td>
            @unless ($compact ?? false)<td><code class="dim">{{ $tenant->database }}</code></td>@endunless
            <td>
                <div class="actions">
                    <a href="{{ route('admin.tenants.show', $tenant) }}" class="btn btn-sm btn-icon" title="View"><x-icon name="eye" /></a>
                    <a href="{{ route('admin.tenants.edit', $tenant) }}" class="btn btn-sm btn-icon" title="Edit"><x-icon name="edit" /></a>
                    @unless ($compact ?? false)
                    <form method="POST" action="{{ route('admin.tenants.destroy', $tenant) }}" data-confirm="Delete {{ $tenant->name }} and its entire database? This cannot be undone.">
                        @csrf @method('DELETE')
                        <button class="btn btn-sm btn-icon btn-danger" title="Delete"><x-icon name="trash" /></button>
                    </form>
                    @endunless
                </div>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@endif
