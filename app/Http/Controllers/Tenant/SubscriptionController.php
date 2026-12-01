<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\Tenancy\TenantContext;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function show(TenantContext $ctx): View
    {
        return view('tenant.subscription', [
            'tenant' => $ctx->tenant->loadMissing('plan'),
            'plans' => Plan::where('is_active', true)->orderBy('price')->get(),
        ]);
    }
}
