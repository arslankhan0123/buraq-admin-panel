<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Site;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $me = Auth::user();
        $online = UserLocation::query()->where('recorded_at', '>', now()->subMinutes(UserLocation::ONLINE_MINUTES));
        if ($me->ownsOnly('locations')) {
            $online->where('user_id', $me->id);
        }

        $stats = [
            'users' => $me->limit(User::where('role', '!=', User::ROLE_MASTER), 'users')->count(),
            'companies' => $me->limit(Company::query(), 'companies')->count(),
            'sites' => $me->limit(Site::query(), 'sites')->count(),
            'online' => $online->distinct('user_id')->count('user_id'),
        ];

        $sitesByCompany = $me->limit(Company::withCount('sites'), 'companies')->orderByDesc('sites_count')->take(6)->get();
        $recentSites = $me->limit(Site::with('company'), 'sites')->latest()->take(5)->get();
        $recentUsers = $me->limit(User::where('role', '!=', User::ROLE_MASTER), 'users')->latest()->take(5)->get();

        return view('admin.dashboard', compact('stats', 'sitesByCompany', 'recentSites', 'recentUsers'));
    }
}
