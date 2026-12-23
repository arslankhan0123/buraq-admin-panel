<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function index(Request $request): View
    {
        $sites = Auth::user()->limit(Site::with('company'), 'sites')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->when($request->filled('company'), fn ($q) => $q->where('company_id', $request->integer('company')))
            ->latest()->paginate(10)->withQueryString();

        return view('admin.sites.index', [
            'sites' => $sites,
            'companies' => $this->companies(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->companies()->isNotEmpty()) {
            return redirect()->route('admin.companies.create')->with('warning', 'Add a company first, then add its sites.');
        }

        return view('admin.sites.form', [
            'site' => new Site(['status' => 'active', 'company_id' => $request->integer('company') ?: null]),
            'companies' => $this->companies(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Site::create($this->validated($request) + ['created_by' => Auth::id()]);

        return redirect()->route('admin.sites.index')->with('success', 'Site added.');
    }

    public function edit(Site $site): View
    {
        $this->guard($site);

        return view('admin.sites.form', [
            'site' => $site,
            'companies' => $this->companies(),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $this->guard($site);
        $site->update($this->validated($request));

        return redirect()->route('admin.sites.index')->with('success', 'Site updated.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->guard($site);
        $site->delete();

        return back()->with('success', 'Site deleted.');
    }

    /** @return array<string, mixed> */
    /** The companies this user may pick from (all, or only their own). */
    protected function companies()
    {
        return Auth::user()->limit(Company::query(), 'companies')->orderBy('name')->get(['id', 'name']);
    }

    protected function guard(Site $site): void
    {
        abort_unless(Auth::user()->canSee('sites', $site), 404);
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'company_id' => ['required', Rule::in($this->companies()->pluck('id')->all())],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
