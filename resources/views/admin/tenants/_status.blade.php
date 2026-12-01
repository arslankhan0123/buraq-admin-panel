@if ($tenant->isSuspended())
    <span class="badge badge-danger">Suspended</span>
@elseif (! $tenant->plan_id)
    <span class="badge badge-muted">No plan</span>
@elseif ($tenant->subscriptionExpired())
    <span class="badge badge-warning">Expired</span>
@else
    <span class="badge badge-success">Active</span>
@endif
