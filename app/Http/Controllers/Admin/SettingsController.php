<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\SmtpTestMail;
use App\Models\Setting;
use App\Support\AppMailer;
use App\Support\Maintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function profile(): View
    {
        return view('admin.settings.profile');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $user->update($data);

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = Auth::user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        $user->update(['password' => $data['password']]);

        return back()->with('success', 'Password changed.');
    }

    public function maintenance(): View
    {
        return view('admin.settings.maintenance', ['groups' => Maintenance::groups()]);
    }

    public function runCommand(string $command): RedirectResponse
    {
        $item = Maintenance::find($command);
        abort_if($item === null, 404);

        $result = Maintenance::run($item);
        Log::info('Maintenance command run from the panel', ['command' => $item['command'], 'user' => Auth::id(), 'ok' => $result['ok']]);

        return redirect()->route('admin.settings.maintenance')->with([
            'command_result' => ['label' => $item['label'], 'command' => 'php artisan '.$item['command'], 'ok' => $result['ok'], 'output' => $result['output']],
        ]);
    }

    public function smtp(): View
    {
        return view('admin.settings.smtp', ['smtp' => Setting::many(AppMailer::KEYS)]);
    }

    public function updateSmtp(Request $request): RedirectResponse
    {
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

    public function testSmtp(Request $request, AppMailer $mailer): RedirectResponse
    {
        $data = $request->validate(['test_email' => ['required', 'email']]);

        try {
            $mailer->send($data['test_email'], new SmtpTestMail);
        } catch (Throwable $e) {
            return back()->with('error', 'Test email failed: '.$e->getMessage());
        }

        return back()->with('success', 'Test email sent to '.$data['test_email'].'.');
    }
}
