<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\Crew;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeItem;
use App\Models\EmployeeProfile;
use App\Models\EmployeeProfileLog;
use App\Models\OrientationAttempt;
use App\Models\PaySlip;
use App\Models\Policy;
use App\Models\PolicySignature;
use App\Models\TaxDocument;
use App\Models\TaxDocumentSubmission;
use App\Models\User;
use App\Support\AppMailer;
use App\Support\EmployeeProfileSections;
use App\Support\Pdf;
use App\Support\ProfileForm;
use App\Support\ProfileOverview;
use App\Support\ProfileWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** The employee profile of one user: worker info, bank details, trades and certificates, office record, tools and history. */
class EmployeeProfileController extends Controller
{
    /** The user whose profile is opened; master admins stay hidden and "own data only" users see only theirs. */
    protected function target(User $user, ?string $tab = null): User
    {
        abort_if($user->isMasterAdmin() && ! Auth::user()->isMasterAdmin(), 404);
        abort_unless(Auth::user()->canSee('users', $user), 404);
        abort_unless($tab === null || isset(EmployeeProfileSections::tabsFor(Auth::user())[$tab]), 403);

        return $user;
    }

    protected function profile(User $user): EmployeeProfile
    {
        return EmployeeProfile::firstOrCreate(['user_id' => $user->id]);
    }

    protected function back(User $user, string $tab, ?string $anchor = null): string
    {
        return route('admin.users.profile', ['user' => $user, 'tab' => $tab]).($anchor ? '#'.$anchor : '');
    }

    protected function log(User $user, string $tab, string $action): void
    {
        EmployeeProfileLog::record($user, Auth::user(), $tab, $action);
    }

    /** May the signed-in person change this user's login email and role? */
    protected function managesAccount(User $user): bool
    {
        return Auth::user()->can('users.edit') && $user->canBeManagedBy(Auth::user());
    }

    /** Roles that can be picked here. Making somebody a master admin (or not one any more) stays on Users → Edit. */
    protected function roles(User $user): array
    {
        if ($user->isMasterAdmin()) {
            return [$user->role => $user->roleLabel()];
        }
        $roles = Auth::user()->assignableRoles();
        unset($roles[User::ROLE_MASTER]);

        return $roles + [$user->role => $user->roleLabel()];
    }

    public function show(Request $request, User $user): View
    {
        $this->target($user);
        $viewer = Auth::user();
        $tabs = EmployeeProfileSections::tabsFor($viewer);
        $tab = (string) $request->query('tab', 'overview');
        abort_if(isset(EmployeeProfileSections::TABS[$tab]) && ! isset($tabs[$tab]), 403);
        $tab = isset($tabs[$tab]) ? $tab : 'overview';

        $data = match ($tab) {
            'overview' => ['o' => ProfileOverview::build($user, $this->profile($user))],
            'worker' => ['roles' => $this->roles($user), 'managesAccount' => $this->managesAccount($user)],
            'bank' => [
                'paySlips' => PaySlip::where('user_id', $user->id)->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')->get(),
                'templates' => TaxDocument::orderBy('type')->get(),
                'submitted' => TaxDocumentSubmission::where('user_id', $user->id)->get()->keyBy('tax_document_id'),
                'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all(),
            ],
            'trades' => [
                'certificates' => $user->certificates()->orderBy('name')->get(),
                'attempts' => OrientationAttempt::where('user_id', $user->id)->orderByDesc('attempted_at')->get(),
            ],
            'office' => [
                'crews' => $this->crews($user),
                'crewId' => $user->crew()->first()?->id,
                'policies' => Policy::where('status', 'active')->orderBy('title')->get(),
                'signed' => PolicySignature::where('user_id', $user->id)->get()->keyBy('policy_id'),
            ],
            'tools' => [
                'out' => $user->items()->out()->orderBy('issued_on')->orderBy('id')->get(),
                'returned' => $user->items()->whereNotNull('returned_on')->orderByDesc('returned_on')->orderByDesc('id')->get(),
            ],
            'history' => [
                'filter' => $filter = isset($tabs[$request->query('section')]) ? $request->query('section') : null,
                'logs' => EmployeeProfileLog::with('actor')->where('user_id', $user->id)
                    ->whereIn('tab', $filter ? [$filter] : array_keys($tabs))->orderByDesc('id')->paginate(25)->withQueryString(),
            ],
            default => [],
        };

        return view('admin.employees.profile', $data + [
            'person' => $user,
            'profile' => $this->profile($user),
            'fields' => EmployeeProfileSections::fields(),
            'tabs' => $tabs,
            'tab' => $tab,
        ]);
    }

    /** Crews this person can be put in, by id. The current one is always listed. */
    protected function crews(User $user): array
    {
        $current = $user->crew()->first();

        return ['' => 'No crew'] + Auth::user()->limit(Crew::query(), 'crews')->orderBy('title')->pluck('title', 'id')->all() + ($current ? [$current->id => $current->title] : []);
    }

    // ───────────── the form of a tab ─────────────

    public function saveTab(Request $request, User $user, string $tab): RedirectResponse
    {
        $fields = EmployeeProfileSections::tabFields($tab);
        abort_if($fields === [], 404);
        $this->target($user, $tab);
        $profile = $this->profile($user);

        ProfileWriter::prepare($request, $fields);
        $rules = ProfileWriter::rules($fields, false);
        foreach ($fields as $key => $f) {
            if (isset($f[3]['source'])) {
                $rules[$key][] = Rule::in(array_filter(array_keys(EmployeeProfileSections::options($f, $profile->{$key}, Auth::user()))));
            }
        }
        if ($tab === 'worker' && $this->managesAccount($user)) {
            $rules['email'] = ['sometimes', 'required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)];
            $rules['role'] = ['sometimes', 'required', Rule::in(array_keys($this->roles($user)))];
        }
        if ($tab === 'office' && Auth::user()->can('crews.edit')) {
            $rules['crew_id'] = ['sometimes', 'nullable', Rule::in(array_filter(array_keys($this->crews($user))))];
        }
        $data = $request->validate($rules);

        $changed = ProfileWriter::save($user, $profile, ProfileWriter::values($request, $fields, $user, $profile, true), Auth::user(), 'panel') !== [];
        $changed = $this->saveAccount($user, array_intersect_key($data, ['email' => 1, 'role' => 1])) || $changed;
        if (array_key_exists('crew_id', $data) && isset($rules['crew_id'])) {
            $changed = $this->saveCrew($user, $data['crew_id'] ? (int) $data['crew_id'] : null) || $changed;
        }

        return redirect($this->back($user, $tab))->with($changed ? 'success' : 'info', $changed ? EmployeeProfileSections::TABS[$tab]['label'].' saved.' : 'Nothing was changed.');
    }

    /** @param  array{email?: string, role?: string}  $account */
    protected function saveAccount(User $user, array $account): bool
    {
        $changes = [];
        $labels = $this->roles($user);
        foreach ($account as $key => $new) {
            if ((string) $user->{$key} !== (string) $new) {
                $changes[] = $key === 'email'
                    ? ['field' => 'Sign-in email', 'old' => $user->email, 'new' => $new]
                    : ['field' => 'Account role', 'old' => $user->roleLabel(), 'new' => $labels[$new] ?? $new];
            }
        }
        if (! $changes) {
            return false;
        }
        $user->update($account);
        $user->unsetRelation('roleRecord');
        EmployeeProfileLog::record($user, Auth::user(), 'worker', 'Account updated', $changes);

        return true;
    }

    protected function saveCrew(User $user, ?int $crewId): bool
    {
        $current = $user->crew()->first();
        if ($current?->id === $crewId) {
            return false;
        }
        // Taking somebody out of a crew needs access to that crew too.
        abort_if($current && ! Auth::user()->canSee('crews', $current), 403, 'You cannot move this employee out of the current crew.');
        $user->crew()->sync($crewId ? [$crewId] : []);
        EmployeeProfileLog::record($user, Auth::user(), 'office', 'Crew changed', [
            ['field' => 'Crew', 'old' => $current?->title, 'new' => $crewId ? Crew::find($crewId)?->title : null],
        ]);

        return true;
    }

    public function verifyBank(User $user): RedirectResponse
    {
        $this->target($user, 'bank');
        $profile = $this->profile($user);
        abort_if(ProfileForm::bankStatus($profile) === null, 422, 'There are no bank details to verify.');
        $profile->forceFill(['bank_verified_at' => now(), 'bank_verified_by' => Auth::id()])->save();
        $this->log($user, 'bank', 'Bank details verified');

        return redirect($this->back($user, 'bank'))->with('success', 'Bank details marked as verified.');
    }

    /** Emails the employee a link to choose a new password. */
    public function sendReset(User $user, AppMailer $mailer): RedirectResponse
    {
        $this->target($user, 'worker');
        abort_unless($this->managesAccount($user), 403);

        try {
            $mailer->send($user->email, new PasswordResetMail($user, Password::broker()->createToken($user)));
        } catch (Throwable $e) {
            Log::warning('Password reset email failed', ['error' => $e->getMessage()]);

            return redirect($this->back($user, 'worker'))->with('error', 'The email could not be sent. Check Settings → Email (SMTP).');
        }
        $this->log($user, 'worker', 'Password reset link sent');

        return redirect($this->back($user, 'worker'))->with('success', 'Reset link sent to '.$user->email.'.');
    }

    // ───────────── files ─────────────

    public function file(User $user, string $field)
    {
        $this->target($user);
        abort_unless(in_array($field, EmployeeProfileSections::fileFields(), true), 404);
        $this->target($user, EmployeeProfileSections::fields()[$field]['tab']);
        $path = $this->profile($user)->{$field};
        abort_unless($path && str_starts_with($path, "employees/{$user->id}/") && Storage::exists($path), 404);

        return $this->open($path, Str::slug(str_replace('_file', '', $field)).'-'.Str::slug($user->name).'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    protected function send(string $path, string $name)
    {
        return Storage::download($path, $name, ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Shows PDFs and photos in the browser; anything else is downloaded. */
    protected function open(string $path, string $name)
    {
        $inline = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true);

        return $inline ? Storage::response($path, $name, ['X-Content-Type-Options' => 'nosniff']) : $this->send($path, $name);
    }

    // ───────────── training certificates ─────────────

    public function storeCertificate(Request $request, User $user): RedirectResponse
    {
        $this->target($user, 'trades');
        $data = $request->validateWithBag('certificate', self::certificateRules());

        $cert = $user->certificates()->create(self::certificateValues($request, $user, $data) + ['status' => 'pending']);
        $this->log($user, 'trades', 'Certificate added: '.$cert->name);

        return redirect($this->back($user, 'trades', 'certificates'))->with('success', $cert->name.' added. It is waiting for review.');
    }

    public static function certificateRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'file' => ['nullable', 'file', 'max:'.EmployeeProfileSections::FILE_MAX_KB, 'mimes:'.EmployeeProfileSections::FILE_TYPES],
        ];
    }

    public static function certificateValues(Request $request, User $user, array $data): array
    {
        $file = $request->file('file');

        return [
            'name' => trim($data['name']), 'issued_on' => $data['issued_on'] ?? null, 'expires_on' => $data['expires_on'] ?? null,
            'file_path' => $file?->store("employees/{$user->id}/certificates"),
            'original_name' => $file ? Str::limit($file->getClientOriginalName(), 150, '') : null,
        ];
    }

    public function reviewCertificate(Request $request, User $user, EmployeeCertificate $certificate): RedirectResponse
    {
        $this->target($user, 'trades');
        abort_unless($certificate->user_id === $user->id, 404);
        $status = $request->validate(['status' => ['required', Rule::in(array_keys(EmployeeCertificate::STATUSES))]])['status'];

        $verified = $status === 'verified';
        $certificate->update(['status' => $status, 'verified_by' => $verified ? Auth::id() : null, 'verified_at' => $verified ? now() : null]);
        $this->log($user, 'trades', 'Certificate '.['pending' => 'set back to review', 'verified' => 'verified', 'rejected' => 'rejected'][$status].': '.$certificate->name);

        return redirect($this->back($user, 'trades', 'certificates'))->with('success', $certificate->name.': '.EmployeeCertificate::STATUSES[$status].'.');
    }

    public function certificateFile(User $user, EmployeeCertificate $certificate)
    {
        $this->target($user, 'trades');
        abort_unless($certificate->user_id === $user->id && $certificate->file_path && Storage::exists($certificate->file_path), 404);

        return $this->open($certificate->file_path, Str::slug($certificate->name).'.'.pathinfo($certificate->file_path, PATHINFO_EXTENSION));
    }

    public function destroyCertificate(User $user, EmployeeCertificate $certificate): RedirectResponse
    {
        $this->target($user, 'trades');
        abort_unless($certificate->user_id === $user->id, 404);
        $certificate->file_path && Storage::delete($certificate->file_path);
        $certificate->delete();
        $this->log($user, 'trades', 'Certificate deleted: '.$certificate->name);

        return redirect($this->back($user, 'trades', 'certificates'))->with('success', 'Certificate deleted.');
    }

    // ───────────── tools & PPE ─────────────

    public function storeItem(Request $request, User $user): RedirectResponse
    {
        $this->target($user, 'tools');
        $data = $request->validateWithBag('item', [
            'name' => ['required', 'string', 'max:160'],
            'asset_id' => ['nullable', 'string', 'max:60', function ($attribute, $value, $fail) {
                if (EmployeeItem::out()->whereRaw('lower(asset_id) = ?', [mb_strtolower(trim($value))])->exists()) {
                    $fail('This asset is already issued. Record its return first.');
                }
            }],
            'issued_on' => ['required', 'date'],
            'condition' => ['nullable', Rule::in(array_keys(EmployeeItem::CONDITIONS))],
        ]);

        $item = $user->items()->create([
            'name' => trim($data['name']), 'asset_id' => filled($data['asset_id'] ?? null) ? trim($data['asset_id']) : null,
            'issued_on' => $data['issued_on'], 'condition' => $data['condition'] ?? null, 'issued_by' => Auth::id(),
        ]);
        $this->log($user, 'tools', 'Item issued: '.$item->name.($item->asset_id ? " ({$item->asset_id})" : ''));

        return redirect($this->back($user, 'tools'))->with('success', $item->name.' issued.');
    }

    public function returnItem(Request $request, User $user, EmployeeItem $item): RedirectResponse
    {
        $this->target($user, 'tools');
        abort_unless($item->user_id === $user->id && $item->returned_on === null, 404);
        $data = $request->validateWithBag('return', [
            'returned_on' => ['required', 'date', 'after_or_equal:'.$item->issued_on->toDateString()],
            'return_condition' => ['required', Rule::in(array_keys(EmployeeItem::RETURN_CONDITIONS))],
            'return_notes' => ['nullable', 'string', 'max:500'],
        ], ['returned_on.after_or_equal' => 'The return date cannot be before the issue date ('.$item->issued_on->format('M j, Y').').']);

        $item->update($data);
        $this->log($user, 'tools', 'Item returned: '.$item->name.($item->asset_id ? " ({$item->asset_id})" : '').', '.$item->return_condition);

        return redirect($this->back($user, 'tools'))->with('success', $item->name.' returned.');
    }

    /** For an employee who signed on paper: marks everything issued so far as received. */
    public function acknowledgeItems(User $user): RedirectResponse
    {
        $this->target($user, 'tools');
        $n = $user->items()->out()->whereNull('acknowledged_at')->update(['acknowledged_at' => now(), 'acknowledged_via' => 'panel']);
        $n && $this->log($user, 'tools', 'Receipt of '.$n.' '.Str::plural('item', $n).' recorded as signed');

        return redirect($this->back($user, 'tools'))->with($n ? 'success' : 'info', $n ? 'Receipt marked as signed.' : 'Nothing to sign.');
    }

    public function receipt(User $user)
    {
        $this->target($user, 'tools');
        $items = $user->items()->out()->whereNotNull('acknowledged_at')->orderBy('issued_on')->get();
        abort_if($items->isEmpty(), 404);

        return Pdf::download('Tools and PPE receipt', $user->name, [], 'pdf.report', [
            'metaTitle' => 'Issued to '.$user->name.' ('.$user->employeeCode().')',
            'columns' => array_map(fn ($l) => ['label' => $l], ['Item', 'Asset ID', 'Issued', 'Condition', 'Signed']),
            'rows' => $items->map(fn ($i) => [$i->name, $i->asset_id ?? '-', $i->issued_on->format('M j, Y'), $i->condition ?? '-',
                $i->acknowledged_at->format('M j, Y g:i A').($i->acknowledged_via === 'app' ? ' in the app' : ' recorded by office')])->all(),
        ]);
    }

    // ───────────── pay slips ─────────────

    public function storePaySlip(Request $request, User $user): RedirectResponse
    {
        $this->target($user, 'bank');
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
        $this->log($user, 'bank', 'Pay slip uploaded');

        return redirect($this->back($user, 'bank', 'payslips'))->with('success', 'Pay slip uploaded.');
    }

    public function paySlip(User $user, PaySlip $slip)
    {
        $this->target($user, 'bank');
        abort_unless($slip->user_id === $user->id && Storage::exists($slip->file_path), 404);

        return $this->send($slip->file_path, Str::slug('payslip-'.$slip->periodLabel()).'.'.pathinfo($slip->file_path, PATHINFO_EXTENSION));
    }

    public function destroyPaySlip(User $user, PaySlip $slip): RedirectResponse
    {
        $this->target($user, 'bank');
        abort_unless($slip->user_id === $user->id, 404);
        Storage::delete($slip->file_path);
        $slip->delete();
        $this->log($user, 'bank', 'Pay slip deleted: '.$slip->periodLabel());

        return redirect($this->back($user, 'bank', 'payslips'))->with('success', 'Pay slip deleted.');
    }

    // ───────────── tax documents ─────────────

    public function storeTax(Request $request, User $user, TaxDocument $tax): RedirectResponse
    {
        $this->target($user, 'bank');
        $request->validate(['file' => ['required', 'file', 'max:'.EmployeeProfileSections::FILE_MAX_KB, 'mimes:pdf,jpg,jpeg,png,doc,docx']]);

        $old = TaxDocumentSubmission::where(['user_id' => $user->id, 'tax_document_id' => $tax->id])->first();
        $old && Storage::delete($old->document_path);

        TaxDocumentSubmission::updateOrCreate(['user_id' => $user->id, 'tax_document_id' => $tax->id], [
            'document_path' => $request->file('file')->store("employees/{$user->id}/tax"),
            'original_name' => Str::limit($request->file('file')->getClientOriginalName(), 150, ''),
        ]);
        $this->log($user, 'bank', 'Tax document uploaded: '.$tax->type);

        return redirect($this->back($user, 'bank', 'tax'))->with('success', $tax->type.' saved.');
    }

    public function taxTemplate(User $user, TaxDocument $tax)
    {
        $this->target($user, 'bank');
        abort_unless($tax->file_path && Storage::exists($tax->file_path), 404);

        return $this->send($tax->file_path, $tax->original_name ?: Str::slug($tax->type).'.'.pathinfo($tax->file_path, PATHINFO_EXTENSION));
    }

    public function tax(User $user, TaxDocument $tax)
    {
        $this->target($user, 'bank');
        $sub = TaxDocumentSubmission::where(['user_id' => $user->id, 'tax_document_id' => $tax->id])->firstOrFail();
        abort_unless(Storage::exists($sub->document_path), 404);

        return $this->send($sub->document_path, $sub->original_name ?: Str::slug($tax->type).'.'.pathinfo($sub->document_path, PATHINFO_EXTENSION));
    }

    public function destroyTax(User $user, TaxDocument $tax): RedirectResponse
    {
        $this->target($user, 'bank');
        $sub = TaxDocumentSubmission::where(['user_id' => $user->id, 'tax_document_id' => $tax->id])->first();
        if ($sub) {
            Storage::delete($sub->document_path);
            $sub->delete();
        }
        $this->log($user, 'bank', 'Tax document removed: '.$tax->type);

        return redirect($this->back($user, 'bank', 'tax'))->with('success', 'Document removed.');
    }

    // ───────────── policies ─────────────

    public function sign(Request $request, User $user, Policy $policy): RedirectResponse
    {
        $this->target($user, 'office');
        abort_unless($policy->status === 'active', 404);
        $data = $request->validate(['signed_on' => ['nullable', 'date']]);

        PolicySignature::updateOrCreate(['user_id' => $user->id, 'policy_id' => $policy->id], [
            'signed_on' => $data['signed_on'] ?? now()->toDateString(), 'recorded_by' => Auth::id(),
        ]);
        $this->log($user, 'office', 'Policy signed: '.$policy->title);

        return redirect($this->back($user, 'office', 'policies'))->with('success', $policy->title.' marked as signed.');
    }

    public function unsign(User $user, Policy $policy): RedirectResponse
    {
        $this->target($user, 'office');
        PolicySignature::where(['user_id' => $user->id, 'policy_id' => $policy->id])->delete();
        $this->log($user, 'office', 'Policy set back to pending: '.$policy->title);

        return redirect($this->back($user, 'office', 'policies'))->with('success', $policy->title.' marked as pending.');
    }

    // ───────────── orientation quiz attempts ─────────────

    public function storeAttempt(Request $request, User $user): RedirectResponse
    {
        $this->target($user, 'trades');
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
        $this->log($user, 'trades', 'Orientation quiz added: '.trim($data['title']));

        return redirect($this->back($user, 'trades', 'quiz'))->with('success', 'Quiz attempt added.');
    }

    public function destroyAttempt(User $user, OrientationAttempt $attempt): RedirectResponse
    {
        $this->target($user, 'trades');
        abort_unless($attempt->user_id === $user->id, 404);
        $attempt->delete();
        $this->log($user, 'trades', 'Orientation quiz deleted: '.$attempt->title);

        return redirect($this->back($user, 'trades', 'quiz'))->with('success', 'Attempt deleted.');
    }
}
