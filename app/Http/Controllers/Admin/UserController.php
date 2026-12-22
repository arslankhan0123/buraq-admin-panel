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
        $users = User::query()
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
        return view('admin.users.form', ['user' => new User(['role' => 'staff', 'status' => 'active'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $generated = blank($data['password'] ?? null);
        $password = $generated ? Str::password(12, symbols: false) : $data['password'];
        $data['password'] = $password;

        $user = User::create($data);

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
        $this->guardAdminAccount($user);

        return view('admin.users.form', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guardAdminAccount($user);

        $data = $this->validated($request, $user);
        $password = $data['password'] ?? null;

        if (! $password) {
            unset($data['password']);
        }

        // Never let the last active (master) admin lock everybody out.
        $staysMaster = $data['role'] === User::ROLE_MASTER && $data['status'] === 'active';
        $staysAdmin = in_array($data['role'], User::ADMIN_ROLES, true) && $data['status'] === 'active';
        if ($user->isMasterAdmin() && ! $staysMaster && $this->lastActiveMaster($user)) {
            return back()->withInput()->with('error', 'At least one active master admin is required.');
        }
        if ($user->isAdmin() && ! $staysAdmin && $this->lastActiveAdmin($user)) {
            return back()->withInput()->with('error', 'At least one active admin is required.');
        }

        $user->update($data);

        if ($request->boolean('send_email')) {
            $this->notify($user, $password, false);
        }

        return redirect()->route('admin.users.index')->with('success', 'User updated.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->guardAdminAccount($user);

        if ($user->is(Auth::user())) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->isMasterAdmin() && $this->lastActiveMaster($user)) {
            return back()->with('error', 'At least one active master admin is required.');
        }

        if ($user->isAdmin() && $this->lastActiveAdmin($user)) {
            return back()->with('error', 'At least one active admin is required.');
        }

        $user->delete();

        return back()->with('success', 'User deleted.');
    }

    protected function lastActiveAdmin(User $user): bool
    {
        return ! User::whereIn('role', User::ADMIN_ROLES)->where('status', 'active')->whereKeyNot($user->id)->exists();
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
        // Only a master admin can hand out the master admin role; admins can create admins, managers and staff.
        $roles = match (true) {
            $actor->isMasterAdmin() => array_keys(User::ROLES),
            $actor->isAdmin() => ['admin', 'manager', 'staff'],
            default => ['manager', 'staff'],
        };

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in($roles)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        // Admins have everything, so nothing is stored for them. Everyone else gets the ticked
        // permissions, and a non-admin can never hand out a permission they do not have themselves.
        $granted = in_array($data['role'], User::ADMIN_ROLES, true) ? null : User::normalizePermissions($data['permissions'] ?? []);
        if ($granted !== null && ! $actor->isAdmin()) {
            $granted = array_values(array_filter($granted, fn ($key) => $actor->hasPermission($key)));
        }
        $data['permissions'] = $granted;

        return $data;
    }

    /** Only admins may touch admin accounts, and only a master admin may touch a master admin. */
    protected function guardAdminAccount(User $user): void
    {
        $actor = Auth::user();

        abort_if($user->isMasterAdmin() && ! $actor->isMasterAdmin(), 403, 'Only a master admin can manage master admin accounts.');
        abort_if($user->isAdmin() && ! $actor->isAdmin(), 403, 'Only an admin can manage admin accounts.');
    }
}
