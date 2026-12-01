<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => Plan::withCount('tenants')->orderBy('price')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => new Plan([
            'billing_cycle' => 'monthly', 'duration_days' => 30, 'is_active' => true,
            'max_users' => 5, 'max_companies' => 1, 'max_sites' => 3, 'features' => [],
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Plan::create($this->validated($request));

        return redirect()->route('admin.plans.index')->with('success', 'Plan created.');
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.form', compact('plan'));
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $plan->update($this->validated($request, $plan));

        return redirect()->route('admin.plans.index')->with('success', 'Plan updated. Tenants on this plan get the new limits right away.');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if ($plan->tenants()->exists()) {
            return back()->with('error', 'This plan still has tenants. Move them to another plan first.');
        }

        $plan->delete();

        return back()->with('success', 'Plan deleted.');
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'max_users' => ['required', 'integer', 'min:0'],
            'max_companies' => ['required', 'integer', 'min:0'],
            'max_sites' => ['required', 'integer', 'min:0'],
            'features' => ['array'],
            'features.*' => [Rule::in(array_keys(Plan::FEATURES))],
        ]);

        $data['features'] = array_values($data['features'] ?? []);
        $data['is_active'] = $request->boolean('is_active');
        $data['slug'] = $plan?->slug ?? $this->uniqueSlug($data['name']);

        return $data;
    }

    protected function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plan';
        $slug = $base;
        $i = 2;
        while (Plan::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
