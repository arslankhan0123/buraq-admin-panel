<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantScoped\TenantUser;
use App\Models\TenantUserDirectory;
use App\Models\User;
use App\Support\Tenancy\TenantDatabaseManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * One login form for everyone: master admins, tenant owners and tenant
 * users. There is intentionally no registration route.
 */
class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, TenantDatabaseManager $databases): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');
        $throttleKey = Str::transliterate(Str::lower($credentials['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        // 1) Master admin
        if (Auth::guard('web')->attempt($credentials, $remember)) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            Auth::guard('web')->user()->forceFill(['last_login_at' => now()])->save();

            return redirect()->intended(route('admin.dashboard'));
        }

        // 2) Tenant owner
        $tenant = Tenant::where('email', $credentials['email'])->first();
        if ($tenant && Hash::check($credentials['password'], $tenant->password)) {
            if ($tenant->isSuspended()) {
                $this->fail('Your account has been suspended. Please contact the administrator.');
            }

            RateLimiter::clear($throttleKey);
            Auth::guard('tenant')->login($tenant, $remember);
            $request->session()->regenerate();
            $tenant->forceFill(['last_login_at' => now()])->save();

            return redirect()->route('tenant.dashboard');
        }

        // 3) Tenant user (lives in the tenant's own database)
        $entry = TenantUserDirectory::with('tenant.plan')->where('email', $credentials['email'])->first();
        if ($entry && $entry->tenant) {
            $databases->connect($entry->tenant);
            $user = TenantUser::where('email', $credentials['email'])->first();

            if ($user && Hash::check($credentials['password'], $user->password)) {
                if ($entry->tenant->isSuspended()) {
                    $this->fail('This workspace has been suspended. Please contact your administrator.');
                }
                if (! $entry->tenant->hasFeature('staff_login')) {
                    $this->fail('User logins are not included in this workspace\'s plan.');
                }
                if (! $user->isActive()) {
                    $this->fail('Your user account is inactive.');
                }

                RateLimiter::clear($throttleKey);
                Auth::guard('staff')->login($user, $remember);
                $request->session()->regenerate();
                $request->session()->put('staff_tenant_id', $entry->tenant_id);
                $user->forceFill(['last_login_at' => now()])->save();

                return redirect()->route('tenant.dashboard');
            }
        }

        RateLimiter::hit($throttleKey);
        $this->fail(__('auth.failed'));
    }

    public function logout(Request $request, TenantDatabaseManager $databases): RedirectResponse
    {
        Auth::guard('web')->logout();
        Auth::guard('tenant')->logout();

        // Staff accounts live in the tenant database, so connect to it first.
        if ($tenant = Tenant::find($request->session()->get('staff_tenant_id'))) {
            $databases->connect($tenant);
            Auth::guard('staff')->logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    protected function fail(string $message): never
    {
        throw ValidationException::withMessages(['email' => $message]);
    }
}
