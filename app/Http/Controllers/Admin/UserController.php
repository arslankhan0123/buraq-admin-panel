<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\UserCredentialsMail;
use App\Models\User;
use App\Support\AppMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class UserController extends Controller
{
    public function __construct(protected AppMailer $mailer) {}

    public function index(Request $request): View
    {
        // Master admins are not listed; every other user is.
        $users = Auth::user()->limit(User::query(), 'users')
            ->where('role', '!=', User::ROLE_MASTER)
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->string('role')))
            ->latest()->paginate(10)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create(): View
    {
        return view('admin.users.form', ['user' => new User(['status' => 'active'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $generated = blank($data['password'] ?? null);
        $password = $generated ? Str::password(12, symbols: false) : $data['password'];
        $data['password'] = $password;

        $user = User::create($data + ['created_by' => Auth::id()]);

        $mailed = $request->boolean('send_email', true) ? $this->notify($user, $password, true) : null;

        return redirect()->route('admin.users.index')->with(
            $mailed === false ? 'warning' : 'success',
            match ($mailed) {
                true => 'User created and login details emailed to '.$user->email.'.',
                false => 'User created, but the email could not be sent. Check your SMTP settings.'.($generated ? " Password: {$password}" : ''),
                null => 'User created.'.($generated ? " Password: {$password}" : ''),
            }
        );
    }

    public function edit(User $user): View
    {
        $this->guardAccount($user);

        return view('admin.users.form', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guardAccount($user);

        $data = $this->validated($request, $user);
        $password = $data['password'] ?? null;

        if (! $password) {
            unset($data['password']);
        }

        // Never let the last active master admin lock everybody out.
        $staysMaster = $data['role'] === User::ROLE_MASTER && $data['status'] === 'active';
        if ($user->isMasterAdmin() && ! $staysMaster && $this->lastActiveMaster($user)) {
            return back()->withInput()->with('error', 'At least one active master admin is required.');
        }

        $user->update($data);

        if ($request->boolean('send_email')) {
            $this->notify($user, $password, false);
        }

        return redirect()->route('admin.users.index')->with('success', 'User updated.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->guardAccount($user);

        if ($user->is(Auth::user())) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->isMasterAdmin() && $this->lastActiveMaster($user)) {
            return back()->with('error', 'At least one active master admin is required.');
        }

        $user->delete();

        return back()->with('success', 'User deleted.');
    }

    protected function lastActiveMaster(User $user): bool
    {
        return ! User::where('role', User::ROLE_MASTER)->where('status', 'active')->whereKeyNot($user->id)->exists();
    }

    protected function notify(User $user, ?string $password, bool $isNew): bool
    {
        try {
            $this->mailer->send($user->email, new UserCredentialsMail($user, $password, $isNew));

            return true;
        } catch (Throwable $e) {
            Log::warning('User email failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?User $user = null): array
    {
        $actor = Auth::user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            // Any role label; only a master admin can hand out the master admin role.
            // An unchanged role is always accepted so other fields of the user can still be edited.
            'role' => ['required', Rule::in(array_unique(array_merge(array_keys($actor->assignableRoles()), $user ? [$user->role] : [])))],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        // A master admin can do everything, so nothing is stored for them. Everyone else gets the ticked
        // permissions, and nobody can hand out a permission they do not have themselves.
        $granted = $data['role'] === User::ROLE_MASTER ? null : User::normalizePermissions($data['permissions'] ?? []);
        if ($granted !== null && ! $actor->isMasterAdmin()) {
            $granted = array_values(array_intersect($granted, $actor->permissionKeys()));
        }
        $data['permissions'] = $granted;

        // "All" is the default; a user limited to their own data cannot hand out wider access than they have.
        $scope = [];
        foreach (array_keys(User::DATA_SCOPES) as $module) {
            $wanted = $request->input("data_scope.{$module}") === 'own' ? 'own' : 'all';
            $scope[$module] = $actor->ownsOnly($module) ? 'own' : $wanted;
        }
        $data['data_scope'] = $data['role'] === User::ROLE_MASTER ? null : $scope;

        // Weeks of shifts a user may go back / ahead; "unlimited" (null) unless the person granting is limited too.
        $weeks = [];
        $mine = $actor->shiftWeeks();
        foreach (['prev', 'next'] as $k) {
            $raw = $request->input("shift_weeks.{$k}");
            $wanted = is_numeric($raw) ? max(0, min(520, (int) $raw)) : null;
            if ($mine[$k] !== null) {
                $wanted = $wanted === null ? $mine[$k] : min($wanted, $mine[$k]);
            }
            $weeks[$k] = $wanted;
        }
        $data['shift_weeks'] = $data['role'] === User::ROLE_MASTER ? null : $weeks;

        return $data;
    }

    /** Master admin accounts are for master admins; nobody manages an account that can do more than they can. */
    protected function guardAccount(User $user): void
    {
        abort_unless($user->canBeManagedBy(Auth::user()), 403, 'You cannot manage this account.');
        abort_unless(Auth::user()->canSee('users', $user), 404);
    }
}
