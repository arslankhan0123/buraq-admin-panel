<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantScoped\Company;
use App\Models\TenantScoped\Site;
use App\Models\TenantScoped\TenantUser;
use App\Rules\UniqueLoginEmail;
use App\Support\Tenancy\TenantDatabaseManager;
use App\Support\Tenancy\TenantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class TenantController extends Controller
{
    public function __construct(protected TenantService $service) {}

    public function index(Request $request): View
    {
        $tenants = Tenant::with('plan')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('owner_name', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('plan'), fn ($q) => $q->where('plan_id', $request->integer('plan')))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('admin.tenants.index', [
            'tenants' => $tenants,
            'plans' => Plan::orderBy('price')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.tenants.form', [
            'tenant' => new Tenant(['status' => Tenant::STATUS_ACTIVE]),
            'plans' => Plan::where('is_active', true)->orderBy('price')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        try {
            [$tenant, $mailed] = $this->service->create($data);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Could not create the tenant database: '.$e->getMessage());
        }

        return redirect()->route('admin.tenants.show', $tenant)->with(
            $mailed ? 'success' : 'warning',
            $mailed
                ? 'Tenant created, database provisioned and login details emailed to '.$tenant->email.'.'
                : 'Tenant created, but the welcome email could not be sent. Check your mail settings and use “Resend login details”.'
        );
    }

    public function show(Tenant $tenant, TenantDatabaseManager $databases): View
    {
        $usage = ['users' => null, 'companies' => null, 'sites' => null];

        try {
            $usage = $databases->run($tenant, fn () => [
                'users' => TenantUser::count(),
                'companies' => Company::count(),
                'sites' => Site::count(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        return view('admin.tenants.show', ['tenant' => $tenant->load('plan'), 'usage' => $usage]);
    }

    public function edit(Tenant $tenant): View
    {
        return view('admin.tenants.form', [
            'tenant' => $tenant,
            'plans' => Plan::orderBy('price')->get(),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $this->validated($request, $tenant);
        $mailed = $this->service->update($tenant, $data, $request->boolean('notify', true));

        return redirect()->route('admin.tenants.show', $tenant)->with(
            $mailed ? 'success' : 'warning',
            $mailed ? 'Tenant updated and notified by email.' : 'Tenant updated, but the email could not be sent.'
        );
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        $this->service->delete($tenant);

        return redirect()->route('admin.tenants.index')->with('success', 'Tenant and its database were deleted.');
    }

    public function renew(Tenant $tenant): RedirectResponse
    {
        $this->service->renew($tenant);

        return back()->with('success', 'Subscription renewed until '.$tenant->fresh()->subscription_ends_at->format('d M Y').'.');
    }

    public function toggleStatus(Tenant $tenant): RedirectResponse
    {
        $tenant->update([
            'status' => $tenant->isSuspended() ? Tenant::STATUS_ACTIVE : Tenant::STATUS_SUSPENDED,
        ]);

        return back()->with('success', 'Tenant is now '.$tenant->status.'.');
    }

    public function resendCredentials(Request $request, Tenant $tenant): RedirectResponse
    {
        // A fresh password is generated because stored passwords are hashed.
        $password = \Illuminate\Support\Str::password(12, symbols: false);
        $tenant->update(['password' => $password]);

        $mailed = $this->service->sendCredentials($tenant->fresh('plan'), $password, false);

        return back()->with(
            $mailed ? 'success' : 'warning',
            $mailed ? 'A new password was generated and emailed to '.$tenant->email.'.' : 'Password reset, but the email could not be sent.'
        );
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Tenant $tenant = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [$tenant ? 'prohibited' : 'nullable', 'alpha_dash', 'max:40', Rule::unique('tenants', 'slug')],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', new UniqueLoginEmail($tenant?->email)],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'status' => ['required', Rule::in([Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED])],
            'subscription_starts_at' => ['nullable', 'date'],
            'subscription_ends_at' => ['nullable', 'date', 'after_or_equal:subscription_starts_at'],
        ]);
    }
}
