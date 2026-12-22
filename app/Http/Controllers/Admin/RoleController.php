<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Roles: labels (Supervisor, Accountant, ...) that are given to users. */
class RoleController extends Controller
{
    public function index(Request $request): View
    {
        $roles = Role::query()->withCount('users')
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'))
            ->orderByDesc('is_system')->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.roles.index', compact('roles'));
    }

    public function create(): View
    {
        return view('admin.roles.form', ['role' => new Role]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        Role::create($data + ['slug' => Role::slugFor($data['name']), 'is_system' => false]);

        return redirect()->route('admin.roles.index')->with('success', 'Role created.');
    }

    public function edit(Role $role): View
    {
        $this->guard($role);

        return view('admin.roles.form', compact('role'));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->guard($role);

        $role->update($this->validated($request, $role)); // the slug never changes, so users keep their role

        return redirect()->route('admin.roles.index')->with('success', 'Role updated.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->guard($role);

        if ($count = $role->users()->count()) {
            return back()->with('error', "{$count} ".str('user')->plural($count)." still have this role. Give them another role first.");
        }

        $role->delete();

        return back()->with('success', 'Role deleted.');
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:190'],
        ]);
    }

    /** The master admin role is fixed. */
    protected function guard(Role $role): void
    {
        abort_if($role->is_system, 403, 'The master admin role cannot be changed or deleted.');
    }
}
