<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function index(Request $request): View
    {
        $companies = Auth::user()->limit(Company::withCount('sites'), 'companies')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->latest()->paginate(10)->withQueryString();

        return view('admin.companies.index', compact('companies'));
    }

    public function show(Company $company): View
    {
        $this->guard($company);

        return view('admin.companies.show', ['company' => $company->load('sites')]);
    }

    public function create(): View
    {
        return view('admin.companies.form', ['company' => new Company(['status' => 'active'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Company::create($this->validated($request) + ['created_by' => Auth::id()]);

        return redirect()->route('admin.companies.index')->with('success', 'Company added.');
    }

    public function edit(Company $company): View
    {
        $this->guard($company);

        return view('admin.companies.form', compact('company'));
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $this->guard($company);
        $company->update($this->validated($request));

        return redirect()->route('admin.companies.index')->with('success', 'Company updated.');
    }

    public function destroy(Company $company): RedirectResponse
    {
        $this->guard($company);
        $company->delete();

        return redirect()->route('admin.companies.index')->with('success', 'Company and its sites were deleted.');
    }

    /** A user limited to their own companies cannot open anybody else's. */
    protected function guard(Company $company): void
    {
        abort_unless(Auth::user()->canSee('companies', $company), 404);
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
