<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Mail\UserCredentialsMail;
use App\Models\TenantScoped\TenantUser;
use App\Models\TenantUserDirectory;
use App\Rules\UniqueLoginEmail;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class UserController extends Controller
{
    public function __construct(protected TenantContext $ctx, protected TenantMailer $mailer) {}

    public function index(Request $request): View
    {
        $users = TenantUser::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->string('role')))
            ->latest()->paginate(10)->withQueryString();

        return view('tenant.users.index', [
            'users' => $users,
            'used' => TenantUser::count(),
            'limit' => $this->ctx->tenant->limit('users'),
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if ($redirect = $this->guardLimit()) {
            return $redirect;
        }

        return view('tenant.users.form', ['user' => new TenantUser(['role' => 'staff', 'status' => 'active'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->guardLimit()) {
            return $redirect;
        }

        $data = $this->validated($request);
        $password = $data['password'] ?: Str::password(12, symbols: false);
        $data['password'] = $password;

        $user = TenantUser::create($data);
        TenantUserDirectory::create(['tenant_id' => $this->ctx->tenant->id, 'email' => $user->email]);

        $mailed = $request->boolean('send_email', true) ? $this->notify($user, $password, true) : null;

        return redirect()->route('tenant.users.index')->with(
            $mailed === false ? 'warning' : 'success',
            match ($mailed) {
                true => 'User created and login details emailed to '.$user->email.'.',
                false => 'User created, but the email could not be sent. Check your SMTP settings.',
                null => 'User created.',
            }
        );
    }

    public function edit(TenantUser $user): View
    {
        return view('tenant.users.form', compact('user'));
    }

    public function update(Request $request, TenantUser $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $oldEmail = $user->email;
        $password = $data['password'] ?: null;

        if (! $password) {
            unset($data['password']);
        }

        $user->update($data);

        if ($oldEmail !== $user->email) {
            TenantUserDirectory::where('email', $oldEmail)->update(['email' => $user->email]);
        }

        if ($request->boolean('send_email')) {
            $this->notify($user, $password, false);
        }

        return redirect()->route('tenant.users.index')->with('success', 'User updated.');
    }

    public function destroy(TenantUser $user): RedirectResponse
    {
        TenantUserDirectory::where('email', $user->email)->delete();
        $user->delete();

        return back()->with('success', 'User deleted.');
    }

    protected function guardLimit(): ?RedirectResponse
    {
        $limit = $this->ctx->tenant->limit('users');

        if (TenantUser::count() >= $limit) {
            return redirect()->route('tenant.users.index')
                ->with('error', "Your plan allows {$limit} users. Upgrade your subscription to add more.");
        }

        return null;
    }

    protected function notify(TenantUser $user, ?string $password, bool $isNew): bool
    {
        try {
            $this->mailer->send($user->email, new UserCredentialsMail($this->ctx->tenant, $user, $password, $isNew));

            return true;
        } catch (Throwable $e) {
            Log::warning('Tenant user email failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?TenantUser $user = null): array
    {
        $roles = $this->ctx->tenant->hasFeature('user_roles') ? array_keys(TenantUser::ROLES) : ['staff'];

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', new UniqueLoginEmail($user?->email)],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in($roles)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);
    }
}
