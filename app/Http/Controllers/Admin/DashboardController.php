<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Site;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'users' => User::where('role', '!=', User::ROLE_MASTER)->count(),
            'companies' => Company::count(),
            'sites' => Site::count(),
            'online' => UserLocation::query()
                ->where('recorded_at', '>', now()->subMinutes(UserLocation::ONLINE_MINUTES))
                ->distinct('user_id')->count('user_id'),
        ];

        $sitesByCompany = Company::withCount('sites')->orderByDesc('sites_count')->take(6)->get();
        $recentSites = Site::with('company')->latest()->take(5)->get();
        $recentUsers = User::where('role', '!=', User::ROLE_MASTER)->latest()->take(5)->get();

        return view('admin.dashboard', compact('stats', 'sitesByCompany', 'recentSites', 'recentUsers'));
    }
}
