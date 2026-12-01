<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TenantScoped\Company;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function __construct(protected TenantContext $ctx) {}

    public function index(Request $request): View
    {
        $companies = Company::withCount('sites')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->latest()->paginate(10)->withQueryString();

        return view('tenant.companies.index', [
            'companies' => $companies,
            'used' => Company::count(),
            'limit' => $this->ctx->tenant->limit('companies'),
        ]);
    }

    public function show(Company $company): View
    {
        return view('tenant.companies.show', ['company' => $company->load('sites')]);
    }

    public function create(): View|RedirectResponse
    {
        return $this->guardLimit() ?? view('tenant.companies.form', ['company' => new Company(['status' => 'active'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->guardLimit()) {
            return $redirect;
        }

        Company::create($this->validated($request));

        return redirect()->route('tenant.companies.index')->with('success', 'Company added.');
    }

    public function edit(Company $company): View
    {
        return view('tenant.companies.form', compact('company'));
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $company->update($this->validated($request));

        return redirect()->route('tenant.companies.index')->with('success', 'Company updated.');
    }

    public function destroy(Company $company): RedirectResponse
    {
        $company->delete();

        return redirect()->route('tenant.companies.index')->with('success', 'Company and its sites were deleted.');
    }

    protected function guardLimit(): ?RedirectResponse
    {
        $limit = $this->ctx->tenant->limit('companies');

        return Company::count() >= $limit
            ? redirect()->route('tenant.companies.index')->with('error', "Your plan allows {$limit} companies. Upgrade your subscription to add more.")
            : null;
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'registration_no' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
