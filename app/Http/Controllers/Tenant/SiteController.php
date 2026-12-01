<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TenantScoped\Company;
use App\Models\TenantScoped\Site;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function __construct(protected TenantContext $ctx) {}

    public function index(Request $request): View
    {
        $sites = Site::with('company')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->when($request->filled('company'), fn ($q) => $q->where('company_id', $request->integer('company')))
            ->latest()->paginate(10)->withQueryString();

        return view('tenant.sites.index', [
            'sites' => $sites,
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'used' => Site::count(),
            'limit' => $this->ctx->tenant->limit('sites'),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guardLimit()) {
            return $redirect;
        }

        if (! Company::exists()) {
            return redirect()->route('tenant.companies.create')->with('warning', 'Add a company first, then add its sites.');
        }

        return view('tenant.sites.form', [
            'site' => new Site(['status' => 'active', 'company_id' => $request->integer('company') ?: null]),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->guardLimit()) {
            return $redirect;
        }

        Site::create($this->validated($request));

        return redirect()->route('tenant.sites.index')->with('success', 'Site added.');
    }

    public function edit(Site $site): View
    {
        return view('tenant.sites.form', [
            'site' => $site,
            'companies' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $site->update($this->validated($request));

        return redirect()->route('tenant.sites.index')->with('success', 'Site updated.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $site->delete();

        return back()->with('success', 'Site deleted.');
    }

    protected function guardLimit(): ?RedirectResponse
    {
        $limit = $this->ctx->tenant->limit('sites');

        return Site::count() >= $limit
            ? redirect()->route('tenant.sites.index')->with('error', "Your plan allows {$limit} sites. Upgrade your subscription to add more.")
            : null;
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'company_id' => ['required', Rule::exists('tenant.companies', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
