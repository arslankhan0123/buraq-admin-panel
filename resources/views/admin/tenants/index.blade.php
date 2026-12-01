@extends('layouts.app')
@section('title', 'Tenants')
@section('content')
<div class="page-head">
    <div>
        <h1>Tenants</h1>
        <p>Every tenant has its own database and subscription.</p>
    </div>
    <a href="{{ route('admin.tenants.create') }}" class="btn btn-primary"><x-icon name="plus" /> New tenant</a>
</div>

<div class="card">
    <form class="toolbar" method="GET">
        <div class="input-icon" style="flex:1;max-width:320px"><x-icon name="search" /><input class="input" name="q" value="{{ request('q') }}" placeholder="Search name, owner or email"></div>
        <select name="status" class="select" style="max-width:170px">
            <option value="">All statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="suspended" @selected(request('status') === 'suspended')>Suspended</option>
        </select>
        <select name="plan" class="select" style="max-width:190px">
            <option value="">All plans</option>
            @foreach ($plans as $plan)
                <option value="{{ $plan->id }}" @selected((int) request('plan') === $plan->id)>{{ $plan->name }}</option>
            @endforeach
        </select>
        <button class="btn">Filter</button>
        @if (request()->hasAny(['q', 'status', 'plan']))<a href="{{ route('admin.tenants.index') }}" class="btn btn-ghost">Reset</a>@endif
    </form>
    @include('admin.tenants._table')
    {{ $tenants->links() }}
</div>
@endsection
