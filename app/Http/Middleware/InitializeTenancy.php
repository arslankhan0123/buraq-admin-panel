<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the signed-in tenant (owner or staff), connects to the tenant's
 * database and enforces account status / subscription.
 */
class InitializeTenancy
{
    public function __construct(
        protected TenantDatabaseManager $manager,
        protected TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $tenant = null;
        $actor = null;

        if ($owner = Auth::guard('tenant')->user()) {
            $tenant = $owner;
            $actor = $owner;
            $this->manager->connect($tenant);
        } elseif ($tenantId = $request->session()->get('staff_tenant_id')) {
            $tenant = Tenant::find($tenantId);
            if ($tenant) {
                $this->manager->connect($tenant);
                $actor = Auth::guard('staff')->user();
            }
        }

        if (! $tenant || ! $actor) {
            return $this->signOut($request, 'Please sign in to continue.');
        }

        if ($tenant->isSuspended()) {
            return $this->signOut($request, 'This account has been suspended. Please contact the administrator.');
        }

        if ($actor !== $tenant && ($actor->status !== 'active' || ! $tenant->hasFeature('staff_login'))) {
            return $this->signOut($request, 'Your user account is not allowed to sign in.');
        }

        $this->context->tenant = $tenant;
        $this->context->actor = $actor;
        View::share('ctx', $this->context);

        if ($mode !== 'allow-expired' && ! $tenant->subscriptionActive()) {
            return redirect()->route('tenant.subscription');
        }

        return $next($request);
    }

    protected function signOut(Request $request, string $message): Response
    {
        Auth::guard('tenant')->logout();
        Auth::guard('staff')->logout();
        $request->session()->forget('staff_tenant_id');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
