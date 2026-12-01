<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $tenants = Tenant::with('plan')->get();

        $stats = [
            'tenants' => $tenants->count(),
            'active' => $tenants->filter->subscriptionActive()->count(),
            'expiring' => $tenants->filter(fn ($t) => $t->subscriptionActive()
                && $t->subscription_ends_at?->lte(now()->addDays(7)))->count(),
            'mrr' => $tenants->filter->subscriptionActive()->sum(function ($t) {
                if (! $t->plan) {
                    return 0;
                }

                return $t->plan->billing_cycle === 'yearly' ? $t->plan->price / 12 : $t->plan->price;
            }),
        ];

        // Tenants created per month for the last 6 months
        $growth = collect(range(5, 0))->map(function ($i) use ($tenants) {
            $month = now()->startOfMonth()->subMonths($i);

            return [
                'label' => $month->format('M'),
                'count' => $tenants->filter(fn ($t) => $t->created_at->isSameMonth($month))->count(),
            ];
        });

        $plans = Plan::withCount('tenants')->orderBy('price')->get();
        $recent = Tenant::with('plan')->latest()->take(6)->get();

        return view('admin.dashboard', compact('stats', 'growth', 'plans', 'recent'));
    }
}
