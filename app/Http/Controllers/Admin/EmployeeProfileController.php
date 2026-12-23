<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\OrientationAttempt;
use App\Models\PaySlip;
use App\Models\Policy;
use App\Models\PolicySignature;
use App\Models\TaxDocument;
use App\Models\TaxDocumentSubmission;
use App\Models\User;
use App\Support\EmployeeProfileSections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The employee profile of one user: HR details, documents, policies and quiz results. */
class EmployeeProfileController extends Controller
{
    /** The user whose profile is opened; master admins stay hidden and "own data only" users see only theirs. */
    protected function target(User $user): User
    {
        abort_if($user->isMasterAdmin() && ! Auth::user()->isMasterAdmin(), 404);
        abort_unless(Auth::user()->canSee('users', $user), 404);

        return $user;
    }

    protected function profile(User $user): EmployeeProfile
    {
        return EmployeeProfile::firstOrCreate(['user_id' => $user->id]);
    }

    protected function back(User $user, string $anchor): string
    {
        return route('admin.users.profile', $user).'#'.$anchor;
    }

    public function show(User $user): View
    {
        $this->target($user);
        $profile = $this->profile($user);

        $policies = Policy::where('status', 'active')->orderBy('title')->get();
        $signed = PolicySignature::where('user_id', $user->id)->get()->keyBy('policy_id');
        $templates = TaxDocument::orderBy('type')->get();
        $submitted = TaxDocumentSubmission::where('user_id', $user->id)->get()->keyBy('tax_document_id');

        return view('admin.employees.profile', [
            'person' => $user,
            'profile' => $profile,
            'sections' => EmployeeProfileSections::all(),
            'paySlips' => PaySlip::where('user_id', $user->id)->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')->get(),
            'policies' => $policies,
            'signed' => $signed,
            'templates' => $templates,
            'submitted' => $submitted,
            'attempts' => OrientationAttempt::where('user_id', $user->id)->orderByDesc('attempted_at')->get(),
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all(),
        ]);
    }

    // ───────────── sections ─────────────

    public function saveSection(Request $request, User $user, string $section): RedirectResponse
    {
        $this->target($user);
        $def = EmployeeProfileSections::section($section);
        $profile = $this->profile($user);

        $rules = [];
        foreach ($def['fields'] as $key => $f) {
            $rules[$key] = $f[2];
            if ($f[1] === 'file') {
                $rules["remove_{$key}"] = ['nullable', 'boolean'];
            }
        }
        $data = $request->validate($rules);

        $values = [];
        foreach ($def['fields'] as $key => $f) {
            if ($f[1] === 'file') {
                $values[$key] = $this->storeFile($request, $user, $profile, $key);

                continue;
            }
            $values[$key] = filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;
        }
        $profile->forceFill($values)->save();

        return redirect($this->back($user, $section))->with('success', $def['label'].' saved.');
    }

    /** Keeps, replaces or removes the file of one upload input of the profile. */
    protected function storeFile(Request $request, User $user, EmployeeProfile $profile, string $key): ?string
    {
        $current = $profile->{$key};

        if ($request->hasFile($key)) {
            $current && Storage::delete($current);

            return $request->file($key)->store("employees/{$user->id}");
        }
        if ($request->boolean("remove_{$key}") && $current) {
            Storage::delete($current);

            return null;
        }

        return $current;
    }

    public function file(User $user, string $field)
    {
        $this->target($user);
        abort_unless(in_array($field, EmployeeProfileSections::fileFields(), true), 404);
        $path = $this->profile($user)->{$field};
        abort_unless($path && str_starts_with($path, "employees/{$user->id}/") && Storage::exists($path), 404);

        return $this->send($path, Str::slug(str_replace('_file', '', $field)).'-'.Str::slug($user->name).'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    protected function send(string $path, string $name)
    {
        return Storage::download($path, $name, ['X-Content-Type-Options' => 'nosniff']);
    }

    // ───────────── pay slips ─────────────

    public function storePaySlip(Request $request, User $user): RedirectResponse
    {
        $this->target($user);
        $data = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'file' => ['required', 'file', 'max:'.EmployeeProfileSections::FILE_MAX_KB, 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ]);

        PaySlip::create([
            'user_id' => $user->id, 'month' => $data['month'], 'year' => $data['year'], 'uploaded_by' => Auth::id(),
            'file_path' => $request->file('file')->store("employees/{$user->id}/payslips"),
            'original_name' => Str::limit($request->file('file')->getClientOriginalName(), 150, ''),
        ]);

        return redirect($this->back($user, 'payslips'))->with('success', 'Pay slip uploaded.');
    }

    public function paySlip(User $user, PaySlip $slip)
    {
        $this->target($user);
        abort_unless($slip->user_id === $user->id && Storage::exists($slip->file_path), 404);

        return $this->send($slip->file_path, Str::slug('payslip-'.$slip->periodLabel()).'.'.pathinfo($slip->file_path, PATHINFO_EXTENSION));
    }

    public function destroyPaySlip(User $user, PaySlip $slip): RedirectResponse
    {
        $this->target($user);
        abort_unless($slip->user_id === $user->id, 404);
        Storage::delete($slip->file_path);
        $slip->delete();

        return redirect($this->back($user, 'payslips'))->with('success', 'Pay slip deleted.');
    }

    // ───────────── tax documents ─────────────

    public function storeTax(Request $request, User $user, TaxDocument $tax): RedirectResponse
    {
        $this->target($user);
        $request->validate(['file' => ['required', 'file', 'max:'.EmployeeProfileSections::FILE_MAX_KB, 'mimes:pdf,jpg,jpeg,png,doc,docx']]);

        $old = TaxDocumentSubmission::where(['user_id' => $user->id, 'tax_document_id' => $tax->id])->first();
        $old && Storage::delete($old->document_path);

        TaxDocumentSubmission::updateOrCreate(['user_id' => $user->id, 'tax_document_id' => $tax->id], [
            'document_path' => $request->file('file')->store("employees/{$user->id}/tax"),
            'original_name' => Str::limit($request->file('file')->getClientOriginalName(), 150, ''),
        ]);

        return redirect($this->back($user, 'tax'))->with('success', $tax->type.' saved.');
    }

    public function taxTemplate(User $user, TaxDocument $tax)
    {
        $this->target($user);
        abort_unless($tax->file_path && Storage::exists($tax->file_path), 404);

        return $this->send($tax->file_path, $tax->original_name ?: Str::slug($tax->type).'.'.pathinfo($tax->file_path, PATHINFO_EXTENSION));
    }

    public function tax(User $user, TaxDocument $tax)
    {
        $this->target($user);
        $sub = TaxDocumentSubmission::where(['user_id' => $user->id, 'tax_document_id' => $tax->id])->firstOrFail();
        abort_unless(Storage::exists($sub->document_path), 404);

        return $this->send($sub->document_path, $sub->original_name ?: Str::slug($tax->type).'.'.pathinfo($sub->document_path, PATHINFO_EXTENSION));
    }

    public function destroyTax(User $user, TaxDocument $tax): RedirectResponse
    {
        $this->target($user);
        $sub = TaxDocumentSubmission::where(['user_id' => $user->id, 'tax_document_id' => $tax->id])->first();
        if ($sub) {
            Storage::delete($sub->document_path);
            $sub->delete();
        }

        return redirect($this->back($user, 'tax'))->with('success', 'Document removed.');
    }

    // ───────────── policies ─────────────

    public function sign(Request $request, User $user, Policy $policy): RedirectResponse
    {
        $this->target($user);
        abort_unless($policy->status === 'active', 404);
        $data = $request->validate(['signed_on' => ['nullable', 'date']]);

        PolicySignature::updateOrCreate(['user_id' => $user->id, 'policy_id' => $policy->id], [
            'signed_on' => $data['signed_on'] ?? now()->toDateString(), 'recorded_by' => Auth::id(),
        ]);

        return redirect($this->back($user, 'policies'))->with('success', $policy->title.' marked as signed.');
    }

    public function unsign(User $user, Policy $policy): RedirectResponse
    {
        $this->target($user);
        PolicySignature::where(['user_id' => $user->id, 'policy_id' => $policy->id])->delete();

        return redirect($this->back($user, 'policies'))->with('success', $policy->title.' marked as pending.');
    }

    // ───────────── orientation quiz attempts ─────────────

    public function storeAttempt(Request $request, User $user): RedirectResponse
    {
        $this->target($user);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'score' => ['nullable', 'integer', 'between:0,100'],
            'result' => ['required', 'in:passed,failed'],
            'attempted_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        OrientationAttempt::create([
            'user_id' => $user->id, 'title' => trim($data['title']), 'score' => $data['score'] ?? null,
            'passed' => $data['result'] === 'passed', 'attempted_at' => $data['attempted_at'] ?? now(), 'notes' => $data['notes'] ?? null,
        ]);

        return redirect($this->back($user, 'quiz'))->with('success', 'Quiz attempt added.');
    }

    public function destroyAttempt(User $user, OrientationAttempt $attempt): RedirectResponse
    {
        $this->target($user);
        abort_unless($attempt->user_id === $user->id, 404);
        $attempt->delete();

        return redirect($this->back($user, 'quiz'))->with('success', 'Attempt deleted.');
    }
}
