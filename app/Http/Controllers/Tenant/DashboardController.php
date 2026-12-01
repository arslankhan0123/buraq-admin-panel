<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TenantScoped\Company;
use App\Models\TenantScoped\Site;
use App\Models\TenantScoped\TenantUser;
use App\Support\Tenancy\TenantContext;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(TenantContext $ctx): View
    {
        $tenant = $ctx->tenant->loadMissing('plan');

        $usage = [
            'users' => ['used' => TenantUser::count(), 'limit' => $tenant->limit('users'), 'label' => 'Users'],
            'companies' => ['used' => Company::count(), 'limit' => $tenant->limit('companies'), 'label' => 'Companies'],
            'sites' => ['used' => Site::count(), 'limit' => $tenant->limit('sites'), 'label' => 'Sites'],
        ];

        $sitesByCompany = Company::withCount('sites')->orderByDesc('sites_count')->take(6)->get();
        $recentSites = Site::with('company')->latest()->take(5)->get();
        $recentUsers = TenantUser::latest()->take(5)->get();

        return view('tenant.dashboard', compact('tenant', 'usage', 'sitesByCompany', 'recentSites', 'recentUsers'));
    }
}
