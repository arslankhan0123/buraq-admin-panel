<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Mail\SmtpTestMail;
use App\Models\TenantScoped\Setting;
use App\Models\TenantUserDirectory;
use App\Rules\UniqueLoginEmail;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function __construct(protected TenantContext $ctx) {}

    public function profile(): View
    {
        return view('tenant.settings.profile');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $actor = $this->ctx->actor;

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', new UniqueLoginEmail($actor->email)],
            'phone' => ['nullable', 'string', 'max:40'],
        ];

        if ($this->ctx->isOwner()) {
            $rules['organization'] = ['required', 'string', 'max:120'];
        }

        $data = $request->validate($rules);

        if ($this->ctx->isOwner()) {
            $actor->update([
                'owner_name' => $data['name'],
                'name' => $data['organization'],
                'email' => $data['email'],
                'phone' => $data['phone'],
            ]);
        } else {
            $old = $actor->email;
            $actor->update(collect($data)->only(['name', 'email', 'phone'])->all());
            if ($old !== $actor->email) {
                TenantUserDirectory::where('email', $old)->update(['email' => $actor->email]);
            }
        }

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($data['current_password'], $this->ctx->actor->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        $this->ctx->actor->update(['password' => $data['password']]);

        return back()->with('success', 'Password changed.');
    }

    public function smtp(): View
    {
        return view('tenant.settings.smtp', [
            'smtp' => Setting::many(TenantMailer::KEYS),
            'allowed' => $this->ctx->tenant->hasFeature('smtp_settings'),
        ]);
    }

    public function updateSmtp(Request $request): RedirectResponse
    {
        abort_unless($this->ctx->tenant->hasFeature('smtp_settings'), 403, 'Custom SMTP is not included in your plan.');

        $data = $request->validate([
            'smtp_host' => ['required', 'string', 'max:190'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_username' => ['nullable', 'string', 'max:190'],
            'smtp_password' => ['nullable', 'string', 'max:190'],
            'smtp_encryption' => ['nullable', Rule::in(['tls', 'ssl', 'none'])],
            'mail_from_address' => ['required', 'email', 'max:190'],
            'mail_from_name' => ['nullable', 'string', 'max:120'],
        ]);

        // Keep the saved password when the field is left blank.
        if (blank($data['smtp_password'] ?? null)) {
            unset($data['smtp_password']);
        }

        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }

        return back()->with('success', 'SMTP settings saved.');
    }

    public function testSmtp(Request $request, TenantMailer $mailer): RedirectResponse
    {
        $data = $request->validate(['test_email' => ['required', 'email']]);

        try {
            $mailer->send($data['test_email'], new SmtpTestMail($this->ctx->tenant->name));
        } catch (Throwable $e) {
            return back()->with('error', 'Test email failed: '.$e->getMessage());
        }

        return back()->with('success', 'Test email sent to '.$data['test_email'].'.');
    }
}
