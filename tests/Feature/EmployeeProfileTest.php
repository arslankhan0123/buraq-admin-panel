<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\OrientationAttempt;
use App\Models\PaySlip;
use App\Models\Policy;
use App\Models\PolicySignature;
use App\Models\TaxDocument;
use App\Models\TaxDocumentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        $this->seed();
        Storage::fake();

        return User::where('email', 'admin@buraq.test')->firstOrFail();
    }

    /** The Worker Info form as the page posts it. */
    protected function worker(array $x = []): array
    {
        return $x + ['first_name' => 'Muhammad', 'last_name' => 'Ali', 'phone' => '(403) 555-0142', 'city' => 'Calgary', 'province' => 'Alberta', 'preferred_language' => 'English',
            'transportation' => 'Own vehicle', 'emergency_contact_name' => 'Sam Ali', 'emergency_contact_relationship' => 'Brother', 'emergency_contact_phone' => '(403) 555-0172'];
    }

    protected function save(User $u, string $tab, array $data)
    {
        return $this->put(route('admin.users.profile.save', [$u, $tab]), $data);
    }

    protected function page(User $u, string $tab, array $q = [])
    {
        return $this->get(route('admin.users.profile', ['user' => $u, 'tab' => $tab] + $q));
    }

    public function test_users_list_links_to_the_profile_and_every_tab_opens(): void
    {
        $admin = $this->admin();
        $guard = User::factory()->create(['name' => 'Playstore Dev']);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee(route('admin.users.profile', $guard), false);
        foreach (['overview' => 'Current assignment', 'worker' => 'Emergency contact', 'bank' => 'Pay slips', 'trades' => 'Site approvals', 'availability' => 'Weekly availability',
            'office' => 'Employment record', 'tools' => 'Return history', 'history' => 'Nothing recorded yet'] as $tab => $text) {
            $this->page($guard, $tab)->assertOk()->assertSee('Playstore Dev')->assertSee('EMP-'.str_pad($guard->id, 4, '0', STR_PAD_LEFT))->assertSee($text);
        }
    }

    public function test_every_tab_saves_and_sensitive_values_are_encrypted_masked_and_kept(): void
    {
        $admin = $this->admin();
        $guard = User::factory()->create();
        $boss = User::factory()->create(['name' => 'John Smith']);
        $site = \App\Models\Site::create(['name' => 'Riverside Townhomes', 'status' => 'active', 'company_id' => \App\Models\Company::create(['name' => 'C', 'status' => 'active'])->id]);
        $crew = \App\Models\Crew::create(['title' => 'Framing A']);
        $this->actingAs($admin);

        $this->save($guard, 'worker', $this->worker(['email' => 'worker@example.com', 'role' => $guard->role, 'dob' => '2001-01-03']))->assertSessionHasNoErrors();
        $this->save($guard, 'bank', ['payment_method' => 'Direct deposit', 'bank_name' => 'RBC', 'account_number' => '99887766', 'sin' => '123-456-789', 'void_cheque_file' => UploadedFile::fake()->create('cheque.pdf', 40)])->assertSessionHasNoErrors();
        $this->save($guard, 'trades', ['primary_trade' => 'Carpenter', 'trade_level' => 'Apprentice, Year 2', 'skills' => ['Framing', ' framing ', 'Formwork'], 'experience_years' => '3', 'project_site_id' => $site->id, 'site_orientation' => 'Completed'])->assertSessionHasNoErrors();
        $this->save($guard, 'availability', ['availability_mon' => 'available', 'availability_sun' => 'off', 'willing_hours' => '40'])->assertSessionHasNoErrors();
        $this->save($guard, 'office', ['employment_type' => 'Part Time', 'start_date' => '2026-12-17', 'job_position' => 'Guard', 'wage' => 'CAD 26.00', 'pay_frequency' => 'Biweekly', 'supervisor_id' => $boss->id, 'crew_id' => $crew->id, 'project_site_id' => $site->id, 'office_notes' => 'Secret note'])->assertSessionHasNoErrors();

        $p = EmployeeProfile::where('user_id', $guard->id)->firstOrFail();
        $guard->refresh();
        $this->assertSame(['Muhammad Ali', 'worker@example.com', '(403) 555-0142'], [$guard->name, $guard->email, $guard->phone]);
        $this->assertSame('123-456-789', $p->sin);
        $this->assertSame('99887766', $p->account_number);
        $this->assertSame('2001-01-03', $p->dob->toDateString());
        $this->assertSame(['Framing', 'Formwork'], $p->skills);
        $this->assertSame('Framing A', $guard->crew()->first()->title);
        $row = DB::table('employee_profiles')->where('user_id', $guard->id)->first();
        $this->assertStringNotContainsString('123-456-789', $row->sin);
        $this->assertStringNotContainsString('99887766', $row->account_number);

        // The page and the history only ever show dots, and an empty box keeps the stored value.
        $this->page($guard, 'bank')->assertSee('•••• 7766')->assertDontSee('99887766')->assertDontSee('123-456-789')->assertSee('Pending verification');
        $this->page($guard, 'history')->assertSee('Changed (hidden)')->assertDontSee('99887766')->assertDontSee('123-456-789');
        $this->post(route('admin.users.profile.bank.verify', $guard))->assertRedirect();
        $this->save($guard, 'bank', ['bank_name' => 'RBC', 'payment_method' => 'Direct deposit', 'account_number' => '', 'sin' => '']);
        $this->assertSame('99887766', $p->fresh()->account_number);
        $this->assertNotNull($p->fresh()->bank_verified_at);           // nothing changed, still verified
        $this->save($guard, 'bank', ['account_number' => '11112222']);
        $this->assertNull($p->fresh()->bank_verified_at);              // a change has to be checked again

        $this->page($guard, 'overview')->assertSee('Riverside Townhomes')->assertSee('John Smith')->assertSee('Framing A')->assertSee('Formwork');
        $this->get(route('admin.users.profile.file', [$guard, 'void_cheque_file']))->assertOk();
        $file = $p->fresh()->void_cheque_file;
        $this->save($guard, 'bank', ['remove_void_cheque_file' => 1]);
        $this->assertNull($p->fresh()->void_cheque_file);
        Storage::assertMissing($file);

        $this->save($guard, 'worker', $this->worker(['city' => '']))->assertSessionHasErrors('city');
        $this->save($guard, 'office', ['employment_type' => 'Bogus', 'supervisor_id' => 9999])->assertSessionHasErrors(['employment_type', 'supervisor_id']);
        $this->save($guard, 'nonsense', [])->assertNotFound();
        $this->save($guard, 'overview', [])->assertNotFound();
        // A master admin cannot be made from here.
        $this->save($guard, 'worker', $this->worker(['role' => User::ROLE_MASTER]))->assertSessionHasErrors('role');
    }

    public function test_certificates_are_added_reviewed_and_reported_on_the_overview(): void
    {
        $admin = $this->admin();
        $guard = User::factory()->create();
        $this->actingAs($admin);

        $this->post(route('admin.users.profile.certificates.store', $guard), ['name' => 'Fall Protection', 'issued_on' => '2026-12-10', 'expires_on' => '2099-12-10', 'file' => UploadedFile::fake()->create('f.pdf', 10)])->assertSessionHasNoErrors();
        $cert = $guard->certificates()->firstOrFail();
        $this->page($guard, 'overview')->assertSee('Fall Protection awaiting verification')->assertSee('0 of 1');
        $this->get(route('admin.users.profile.certificates.show', [$guard, $cert]))->assertOk();
        $this->put(route('admin.users.profile.certificates.review', [$guard, $cert]), ['status' => 'verified']);
        $this->page($guard, 'overview')->assertDontSee('awaiting verification')->assertSee('1 of 1');
        $this->page($guard, 'trades')->assertSee('Equipment authorization')->assertSee('Approved by'); // labels are not mixed up with the buttons above them
        $cert->update(['expires_on' => now()->subDay()]);
        $this->page($guard, 'overview')->assertSee('Fall Protection expired on')->assertSee('0 of 1');

        $this->post(route('admin.users.profile.certificates.store', $guard), ['name' => 'X', 'issued_on' => '2026-12-10', 'expires_on' => '2026-12-01'])->assertSessionHasErrorsIn('certificate', 'expires_on');
        $this->get(route('admin.users.profile.certificates.show', [User::factory()->create(), $cert]))->assertNotFound();
        $path = $cert->file_path;
        $this->delete(route('admin.users.profile.certificates.destroy', [$guard, $cert]));
        Storage::assertMissing($path);
    }

    public function test_tools_are_issued_signed_and_returned(): void
    {
        $admin = $this->admin();
        [$guard, $other] = User::factory()->count(2)->create()->all();
        $this->actingAs($admin);

        $drill = ['name' => 'Cordless drill', 'asset_id' => 'TL-107', 'issued_on' => '2026-12-15', 'condition' => 'Good'];
        $this->post(route('admin.users.profile.items.store', $guard), $drill)->assertSessionHasNoErrors();
        $this->post(route('admin.users.profile.items.store', $other), ['asset_id' => 'tl-107'] + $drill)->assertSessionHasErrorsIn('item', 'asset_id');
        $item = $guard->items()->firstOrFail();

        $this->page($guard, 'tools')->assertSee('TL-107')->assertSee('1 of 1 not signed');
        $h = ['Authorization' => 'Bearer '.$this->appToken($guard)];
        $this->postJson('/api/profile/update', ['acknowledge_items' => [$item->id]], $h)->assertOk()->assertJsonPath('data.updated_fields', ['toolsPpe.acknowledge_items']);
        $this->page($guard, 'tools')->assertSee('Signed receipt');
        $this->assertSame('application/pdf', $this->get(route('admin.users.profile.items.receipt', $guard))->assertOk()->headers->get('content-type'));

        $url = route('admin.users.profile.items.return', [$guard, $item]);
        $this->put($url, ['returned_on' => '2026-12-01', 'return_condition' => 'Good'])->assertSessionHasErrorsIn('return', 'returned_on');
        // the page says why it was refused
        $tools = route('admin.users.profile', ['user' => $guard, 'tab' => 'tools']);
        $this->from($tools)->followingRedirects()->put($url, ['item_id' => $item->id, 'returned_on' => '2026-12-01', 'return_condition' => 'Good'])->assertSee('The return date cannot be before the issue date (Dec 15, 2026).')->assertSee($url, false);
        $this->put($url, ['returned_on' => '2026-12-20', 'return_condition' => 'Good'])->assertSessionHasNoErrors();
        $this->page($guard, 'tools')->assertSee('Returned Dec 20, 2026')->assertSee('Nothing is issued right now');
        $this->post(route('admin.users.profile.items.store', $other), $drill)->assertSessionHasNoErrors();
    }

    public function test_bank_and_office_tabs_need_their_own_permission(): void
    {
        $this->admin();
        $guard = User::factory()->create();
        EmployeeProfile::create(['user_id' => $guard->id, 'void_cheque_file' => "employees/{$guard->id}/x.pdf", 'account_number' => '55554444']);
        Storage::put("employees/{$guard->id}/x.pdf", 'x');
        \App\Models\EmployeeProfileLog::record($guard, null, 'bank', 'Bank details verified');
        $viewer = User::factory()->permitted(['users.view', 'users.profile', 'settings.profile_api'])->create();
        $this->actingAs($viewer);

        $this->page($guard, 'overview')->assertOk()->assertDontSee('Bank Details')->assertDontSee('Office Use');
        $this->page($guard, 'bank')->assertForbidden();
        $this->page($guard, 'office')->assertForbidden();
        $this->save($guard, 'bank', ['bank_name' => 'Mine'])->assertForbidden();
        $this->post(route('admin.users.profile.bank.verify', $guard))->assertForbidden();
        $this->get(route('admin.users.profile.file', [$guard, 'void_cheque_file']))->assertForbidden();
        $this->page($guard, 'history')->assertDontSee('Bank details verified');
        $this->page($guard, 'history', ['section' => 'bank'])->assertDontSee('Bank details verified');
        $this->getJson(route('admin.settings.profile-api.preview', $guard))->assertOk()->assertJsonMissing(['key' => 'account_number'])->assertJsonMissing(['key' => 'wage']);

        // No right to edit users: the login email, the role and the reset link are out of reach.
        $this->save($guard, 'worker', $this->worker(['email' => 'taken@over.test']));
        $this->assertNotSame('taken@over.test', $guard->fresh()->email);
        $this->post(route('admin.users.profile.reset-link', $guard))->assertForbidden();

        $payroll = User::factory()->permitted(['users.payroll'])->create();
        $this->assertContains('users.profile', User::normalizePermissions(['users.payroll']));
        $this->assertNotNull($payroll);
    }

    public function test_reset_link_is_emailed_and_sets_a_new_password(): void
    {
        $admin = $this->admin();
        $guard = User::factory()->create();
        $token = $this->appToken($guard);
        \Illuminate\Support\Facades\Mail::fake();

        $this->actingAs($admin)->post(route('admin.users.profile.reset-link', $guard))->assertSessionHas('success');
        $link = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PasswordResetMail::class, function ($m) use (&$link, $guard) { $link = $m->token; return $m->hasTo($guard->email); });

        $this->get(route('password.reset', ['token' => $link, 'email' => $guard->email]))->assertOk()->assertSee('Choose a new password');
        $new = ['email' => $guard->email, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'];
        $this->post(route('password.update'), $new + ['token' => 'wrong'])->assertSessionHasErrors('email');
        $this->post(route('password.update'), $new + ['token' => $link])->assertSessionHas('done');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('brand-new-pass', $guard->fresh()->password));
        $this->getJson('/api/profile/show', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->post(route('password.update'), $new + ['token' => $link])->assertSessionHasErrors('email'); // works once
    }

    public function test_app_overview_and_certificates(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $h = ['Authorization' => 'Bearer '.$this->appToken($user), 'Accept' => 'application/json'];

        $crew = \App\Models\Crew::create(['title' => 'Framing A']);
        $crew->users()->sync([$user->id]);
        $monday = now()->startOfWeek();
        $crew->schedules()->create(['week_start_date' => $monday->toDateString()])->shifts()->create(['date' => $monday->toDateString(), 'shift_name' => 'Day', 'start_time' => '07:00', 'end_time' => '16:00']);
        EmployeeProfile::create(['user_id' => $user->id, 'availability_sun' => 'off']);

        $this->actingAs($admin);
        $this->page($user, 'overview')->assertSee('9 h')->assertSee('7am – 4pm');

        // the crew shows in the app too, and a certificate file is only for its owner
        $crewField = collect($this->getJson('/api/profile/form', $h)->json('data.form.tabs'))->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'])->firstWhere('key', 'crew');
        $this->assertSame('Framing A', $crewField['value']);
        $this->post('/api/profile/update', ['certificates' => [['name' => 'CSTS', 'file' => UploadedFile::fake()->create('c.pdf', 10)]]], $h)->assertOk();
        $url = $this->getJson('/api/profile/show', $h)->json('data.profile.tabs.2.sections.2.rows.0.file_url');
        $this->get($url, $h)->assertOk();
        $this->getJson($url, ['Authorization' => 'Bearer '.$this->appToken($other)])->assertNotFound();
    }

    public function test_the_app_has_only_four_profile_endpoints_and_the_old_ones_are_gone(): void
    {
        $this->admin();
        $user = User::factory()->create();
        $boss = User::factory()->create(['name' => 'John Smith']);
        $h = ['Authorization' => 'Bearer '.$this->appToken($user)];
        foreach (['profile', 'profile/overview', 'profile/certificates', 'profile/items', 'profile/form/bank'] as $old) {
            $this->getJson("/api/{$old}", $h)->assertNotFound();
        }

        // every tab can be filled in from the app and shows on the panel
        $this->postJson('/api/profile/update', ['wage' => 'CAD 26.00', 'supervisor_id' => $boss->id, 'dob' => '1998-04-12', 'site_orientation' => 'Completed', 'offer_salary' => '50', 'work_eligibility_status' => 'Verified', 'role' => 'master_admin'], $h)
            ->assertOk()->assertJsonPath('data.ignored_fields', ['officeUse.work_eligibility_status', 'workerInfo.role']);
        $this->postJson('/api/profile/update', ['supervisor_id' => 9999], $h)->assertStatus(422);
        $p = EmployeeProfile::where('user_id', $user->id)->first();
        $p->update(['office_notes' => 'x']);
        \App\Models\EmployeeProfileLog::record($user, null, 'office', 'Office Use updated', [['field' => 'Internal notes', 'old' => null, 'new' => 'Text changed']]);

        // show: readable values, the history, and nothing of the internal notes
        $show = $this->getJson('/api/profile/show', $h)->assertOk()->assertDontSee('Internal notes')->json('data.profile.tabs');
        $this->assertSame(['workerInfo', 'bankDetails', 'tradesSafety', 'availability', 'officeUse', 'toolsPpe', 'history'], array_column($show, 'key'));
        $values = collect($show)->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'] ?? [])->pluck('value', 'key');
        $this->assertSame(['CAD 26.00', 'John Smith', 'Apr 12, 1998'], [$values['wage'], $values['supervisor_id'], $values['dob']]);
        $this->assertNotEmpty($show[6]['sections'][0]['rows']);
    }

    public function test_pay_slips_tax_documents_policies_and_quiz_attempts(): void
    {
        $admin = $this->admin();
        $guard = User::factory()->create();
        $this->actingAs($admin);

        // HR settings: a policy and a tax form
        $this->post(route('admin.settings.hr.policies.store'), ['title' => 'Code Of Conduct', 'document' => UploadedFile::fake()->create('c.pdf', 10)])->assertSessionHasNoErrors();
        $this->post(route('admin.settings.hr.templates.store'), ['type' => 'Td1-Fill', 'file' => UploadedFile::fake()->create('td1.pdf', 10)])->assertSessionHasNoErrors();
        $policy = Policy::firstOrFail();
        $tax = TaxDocument::firstOrFail();
        $this->get(route('admin.settings.hr'))->assertOk()->assertSee('Code Of Conduct')->assertSee('Td1-Fill');

        // pay slip
        $this->post(route('admin.users.profile.payslips.store', $guard), ['month' => 10, 'year' => 2026, 'file' => UploadedFile::fake()->create('slip.pdf', 20)])->assertSessionHasNoErrors();
        $slip = PaySlip::firstOrFail();
        $this->page($guard, 'bank')->assertSee('October 2026');
        $this->get(route('admin.users.profile.payslips.show', [$guard, $slip]))->assertOk();
        $this->post(route('admin.users.profile.payslips.store', $guard), ['month' => 13, 'year' => 2026])->assertSessionHasErrors(['month', 'file']);

        // policy sign / undo
        $this->page($guard, 'office')->assertSee('Pending');
        $this->post(route('admin.users.profile.policies.sign', [$guard, $policy]), ['signed_on' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14', PolicySignature::firstOrFail()->signed_on->toDateString());
        $this->page($guard, 'office')->assertSee('Signed on 14 Dec 2026');
        $this->delete(route('admin.users.profile.policies.unsign', [$guard, $policy]));
        $this->assertSame(0, PolicySignature::count());

        // tax form: template download, upload (replace keeps one row), download, remove
        $this->get(route('admin.users.profile.tax.template', [$guard, $tax]))->assertOk();
        $this->post(route('admin.users.profile.tax.store', [$guard, $tax]), ['file' => UploadedFile::fake()->create('mine.pdf', 20)])->assertSessionHasNoErrors();
        $this->post(route('admin.users.profile.tax.store', [$guard, $tax]), ['file' => UploadedFile::fake()->create('mine2.pdf', 20)]);
        $this->assertSame(1, TaxDocumentSubmission::count());
        $this->get(route('admin.users.profile.tax.show', [$guard, $tax]))->assertOk();
        $this->delete(route('admin.users.profile.tax.destroy', [$guard, $tax]));
        $this->assertSame(0, TaxDocumentSubmission::count());

        // quiz attempts
        $this->post(route('admin.users.profile.attempts.store', $guard), ['title' => 'NEW HIRE ORIENTATION EXAM', 'score' => 100, 'result' => 'passed'])->assertSessionHasNoErrors();
        $this->page($guard, 'trades')->assertSee('NEW HIRE ORIENTATION EXAM')->assertSee('Score: 100%')->assertSee('Passed');
        $this->delete(route('admin.users.profile.attempts.destroy', [$guard, OrientationAttempt::firstOrFail()]));
        $this->assertSame(0, OrientationAttempt::count());
    }

    public function test_permissions_scope_and_master_admin_are_respected(): void
    {
        $admin = $this->admin();
        $mine = User::factory()->permitted(['users.view', 'users.profile'])->create(['created_by' => $admin->id, 'data_scope' => ['users' => 'own']]);
        $other = User::factory()->create();
        $ownGuard = User::factory()->create(['created_by' => $mine->id]);
        $noProfile = User::factory()->permitted(['users.view'])->create();

        // without the permission there is no button and no page
        $this->actingAs($noProfile)->get(route('admin.users.index'))->assertDontSee('Employee profile');
        $this->get(route('admin.users.profile', $other))->assertForbidden();

        // "only users I added" opens their own people, not somebody else's, and never a master admin
        $this->actingAs($mine)->get(route('admin.users.profile', $ownGuard))->assertOk();
        $this->get(route('admin.users.profile', $other))->assertNotFound();
        $this->get(route('admin.users.profile', $admin))->assertNotFound();
        $this->post(route('admin.users.profile.attempts.store', $other), ['title' => 'x', 'result' => 'passed'])->assertNotFound();

        // HR documents settings need their own permission
        $this->get(route('admin.settings.hr'))->assertForbidden();
    }

    protected function appToken(User $user): string
    {
        $user->update(['password' => 'user-pass-123']);

        return $this->postJson('/api/login', ['email' => $user->email, 'password' => 'user-pass-123'])->assertOk()->json('data.token');
    }

    public function test_app_gets_the_profile_as_a_filled_form_and_submits_changes(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        EmployeeProfile::create(['user_id' => $user->id, 'first_name' => 'Sara', 'sin' => '123 456 789']);
        $h = ['Authorization' => 'Bearer '.$this->appToken($user)];

        $form = $this->getJson('/api/profile/form', $h)->assertOk()->json('data.form');
        $fields = collect($form['tabs'])->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertSame('Sara', $fields['first_name']['value']);
        $this->assertSame('••• ••• •••', $fields['sin']['value']);
        $this->assertArrayNotHasKey('office_notes', $fields->all());
        $this->assertNull($fields['city']['value']);
        $this->assertFalse($fields['city']['filled']);
        $this->assertTrue($fields['wage']['editable']);
        $this->assertFalse($fields['role']['editable']);

        $this->postJson('/api/profile/update', ['city' => 'Lahore', 'dob' => '1995-04-12', 'wage' => '99/hr', 'unable_days' => '', 'sin' => '••• ••• •••', 'skills' => 'Framing, Formwork'], $h)
            ->assertOk()->assertJsonPath('message', 'Profile updated.');
        $p = EmployeeProfile::where('user_id', $user->id)->first();
        $this->assertSame('Lahore', $p->city);
        $this->assertSame('1995-04-12', $p->dob->format('Y-m-d'));
        $this->assertSame('123 456 789', $p->sin);   // a masked value sent back changes nothing
        $this->assertSame(['Framing', 'Formwork'], $p->skills);
        $this->assertSame('Sara', $p->first_name);   // not sent → untouched
        $this->assertSame('99/hr', $p->wage);

        $this->postJson('/api/profile/update', ['personal_email' => 'nope'], $h)->assertStatus(422);

        Storage::fake();
        $this->post('/api/profile/update', ['security_license_file' => UploadedFile::fake()->create('l.pdf', 50, 'application/pdf')], $h + ['Accept' => 'application/json'])->assertOk();
        $url = collect($this->getJson('/api/profile/form', $h)->json('data.form.tabs'))->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'])->firstWhere('key', 'security_license_file')['value']['url'];
        $this->get($url, $h)->assertOk();
        // another user cannot read it
        $other = User::factory()->create();
        $this->getJson('/api/profile/files/security_license_file', ['Authorization' => 'Bearer '.$this->appToken($other)])->assertNotFound();
    }

    public function test_app_submits_the_full_form_section_by_section_and_missing_data_is_kept(): void
    {
        $this->admin();
        $user = User::factory()->create();
        $h = ['Authorization' => 'Bearer '.$this->appToken($user), 'Accept' => 'application/json'];
        EmployeeProfile::create(['user_id' => $user->id, 'dob' => '1995-04-12', 'bank_name' => 'RBC', 'account_number' => '99887766', 'office_notes' => 'x']);

        // the form has the tabs of the panel, with every section of each
        $form = $this->getJson('/api/profile/form', $h)->assertOk()->json('data.form');
        $this->assertSame(['workerInfo', 'bankDetails', 'tradesSafety', 'availability', 'officeUse', 'toolsPpe'], array_column($form['tabs'], 'key'));
        $this->assertSame(['personal', 'emergency', 'account'], array_column($form['tabs'][0]['sections'], 'key'));
        $this->assertSame(['trade', 'approvals', 'certificates'], array_column($form['tabs'][2]['sections'], 'key'));

        // all sections in one request; empty, null and missing values change nothing
        $r = $this->postJson('/api/profile/update', [
            'workerInfo' => ['first_name' => 'Muhammad', 'last_name' => 'Ali', 'city' => 'Calgary', 'dob' => '', 'province' => null],
            'bankDetails' => ['payment_method' => 'Direct deposit', 'account_number' => '•••• 7766'],
            'tradesSafety' => ['primary_trade' => 'Carpenter', 'skills' => ['Framing']],
            'availability' => ['availability_mon' => 'available'],
            'officeUse' => ['wage' => '99', 'office_notes' => 'hacked'],
        ], $h)->assertOk();
        $this->assertEqualsCanonicalizing(['workerInfo.first_name', 'workerInfo.last_name', 'workerInfo.city', 'bankDetails.payment_method', 'tradesSafety.primary_trade', 'tradesSafety.skills', 'availability.availability_mon', 'officeUse.wage'], $r->json('data.updated_fields'));
        $this->assertSame(['officeUse.office_notes'], $r->json('data.ignored_fields'));
        $p = EmployeeProfile::where('user_id', $user->id)->first();
        $this->assertSame(['1995-04-12', 'RBC', '99887766', 'x', '99'], [$p->dob->toDateString(), $p->bank_name, $p->account_number, $p->office_notes, $p->wage]);

        // sending the fetched values back as they are changes nothing (the phone comes from the account until the profile has one)
        $p->update(['phone' => $user->phone]);
        $values = collect($this->getJson('/api/profile/form', $h)->json('data.form.tabs'))->flatMap(fn ($t) => $t['sections'])->mapWithKeys(fn ($s) => [$s['key'] => collect($s['fields'])->pluck('value', 'key')->all()])->all();
        $this->postJson('/api/profile/update', $values, $h)->assertOk()->assertJsonPath('data.updated_fields', []);

        // clearing is only possible on purpose
        $this->postJson('/api/profile/update', ['clear_fields' => ['dob']], $h)->assertOk();
        $this->assertNull($p->fresh()->dob);
        $this->postJson('/api/profile/update', ['clear_fields' => ['city']], $h)->assertStatus(422);

        // one mistake anywhere stores nothing
        $this->postJson('/api/profile/update', ['workerInfo' => ['city' => 'Edmonton', 'sign_in_email' => 'nope']], $h)->assertStatus(422)->assertJsonValidationErrors(['workerInfo.sign_in_email']);
        $this->assertSame('Calgary', $p->fresh()->city);

        // files and new certificates inside their sections
        $r = $this->post('/api/profile/update', [
            'bankDetails' => ['void_cheque_file' => UploadedFile::fake()->create('v.pdf', 10)],
            'tradesSafety' => ['certificates' => [['id' => 5, 'name' => 'Old row'], ['name' => 'Fall Protection', 'expires_on' => '2099-01-01', 'file' => UploadedFile::fake()->create('c.pdf', 10)]]],
        ], $h)->assertOk();
        $this->assertEqualsCanonicalizing(['bankDetails.void_cheque_file', 'tradesSafety.certificates'], $r->json('data.updated_fields'));
        $this->assertSame(['Fall Protection'], $user->certificates()->pluck('name')->all());
        Storage::assertExists($p->fresh()->void_cheque_file);
        $this->post('/api/profile/update', ['tradesSafety' => ['certificates' => [['name' => 'No file']]]], $h)->assertStatus(422)->assertJsonValidationErrors(['tradesSafety.certificates.0.file']);
    }

    public function test_the_form_can_be_sent_back_the_way_it_was_received(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['phone' => '123']);
        $h = ['Authorization' => 'Bearer '.$this->appToken($user), 'Accept' => 'application/json'];
        EmployeeProfile::create(['user_id' => $user->id, 'first_name' => 'Sara', 'last_name' => 'Khan', 'phone' => '123', 'sin' => '123456789', 'wage' => '26', 'skills' => ['Framing'], 'void_cheque_file' => "employees/{$user->id}/v.pdf"]);
        $user->certificates()->create(['name' => 'CSTS', 'status' => 'verified']);

        // every input of the panel is in the form (the internal notes and panel-only controls aside)
        $form = $this->getJson('/api/profile/form', $h)->assertOk()->json('data.form');
        $keys = collect($form['tabs'])->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'])->pluck('key');
        $this->assertSame(['office_notes'], array_values(array_diff(array_keys(\App\Support\EmployeeProfileSections::fields()), $keys->all())));

        $this->postJson('/api/profile/update', ['form' => $form], $h)->assertOk()->assertJsonPath('data.updated_fields', [])->assertJsonPath('data.ignored_fields', []);

        foreach ($form['tabs'] as &$tab) {
            foreach ($tab['sections'] as &$section) {
                foreach ($section['fields'] as &$f) {
                    $f['value'] = ['city' => 'Calgary', 'skills' => ['Framing', 'Roofing'], 'wage' => '99'][$f['key']] ?? $f['value'];
                }
            }
        }
        unset($tab, $section, $f);
        $this->postJson('/api/profile/update', $form, $h)->assertOk()->assertJsonPath('data.updated_fields', ['workerInfo.city', 'tradesSafety.skills', 'officeUse.wage']);
        $p = EmployeeProfile::where('user_id', $user->id)->first();
        $this->assertSame(['Calgary', ['Framing', 'Roofing'], '123456789', '99'], [$p->city, $p->skills, $p->sin, $p->wage]);
        $this->assertNotNull($p->void_cheque_file);
        $this->assertSame(1, $user->certificates()->count());
    }

    public function test_a_new_database_column_shows_up_in_the_app_form_and_the_admin_page(): void
    {
        $admin = $this->admin();
        \Illuminate\Support\Facades\Schema::table('employee_profiles', function ($t) {
            $t->string('blood_group', 10)->nullable();
            $t->date('visa_expiry')->nullable();
        });
        $user = User::factory()->create();
        DB::table('employee_profiles')->insert(['user_id' => $user->id, 'blood_group' => 'O+']);
        $h = ['Authorization' => 'Bearer '.$this->appToken($user)];

        $fields = collect($this->getJson('/api/profile/form', $h)->json('data.form.tabs'))->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertSame('O+', $fields['blood_group']['value']);
        $this->assertSame('date', $fields['visa_expiry']['type']);
        $this->assertTrue($fields['blood_group']['detected']);
        $this->postJson("/api/profile/update", ["visa_expiry" => "2030-01-02"], $h)->assertOk();
        $this->assertSame('2030-01-02', substr((string) DB::table('employee_profiles')->where('user_id', $user->id)->first()->visa_expiry, 0, 10));

        $this->actingAs($admin)->get(route('admin.settings.profile-api'))->assertOk()->assertSee('blood_group')->assertSee('visa_expiry')->assertSee('2 new columns');
        $this->page($user, 'worker')->assertOk()->assertSee('Blood Group');
    }

    public function test_settings_decide_which_fields_the_app_gets_and_may_change(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['email' => 'w@x.test']);
        $h = ['Authorization' => 'Bearer '.$this->appToken($user), 'Accept' => 'application/json'];
        EmployeeProfile::create(['user_id' => $user->id, 'wage' => '26', 'city' => 'Calgary', 'bank_name' => 'RBC', 'account_number' => '99887766', 'void_cheque_file' => "employees/{$user->id}/v.pdf"]);
        Storage::put("employees/{$user->id}/v.pdf", 'x');
        \App\Models\EmployeeProfileLog::record($user, $admin, 'office', 'Office Use updated', [['field' => 'Hourly rate', 'old' => '20', 'new' => '26']]);
        \App\Models\EmployeeProfileLog::record($user, $admin, 'worker', 'Worker Info updated', [['field' => 'City', 'old' => null, 'new' => 'Calgary']]);

        $catalog = collect(\App\Support\ProfileForm::catalog());
        $ids = fn (array $s) => $s['kind'] === 'list' ? [$s['key']] : array_column($s['fields'], 'key');
        $all = $catalog->flatMap(fn ($t) => $t['sections'])->flatMap($ids)->all();
        $office = $catalog->firstWhere('key', 'officeUse')['sections'];
        $officeIds = collect($office)->flatMap($ids)->all();
        $this->assertContains('certificates', $all);

        // the whole office tab and two bank fields off; city, sign-in email and certificates view only
        $this->actingAs($admin)->put(route('admin.settings.profile-api.update'), [
            'known' => $all, 'show' => array_values(array_diff($all, $officeIds, ['account_number', 'void_cheque_file'])), 'edit' => array_values(array_diff($all, ['city', 'sign_in_email', 'certificates'])),
        ])->assertSessionHas('success');
        $this->get(route('admin.settings.profile-api'))->assertOk()->assertSee('Payroll &amp; banking', false);

        $tabs = $this->getJson('/api/profile/form', $h)->assertOk()->json('data.form.tabs');
        $this->assertSame(['workerInfo', 'bankDetails', 'tradesSafety', 'availability', 'toolsPpe'], array_column($tabs, 'key'));
        $fields = collect($tabs)->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertFalse($fields->has('account_number'));
        $this->assertTrue($fields->has('bank_name'));
        $this->assertFalse($fields['city']['editable']);

        // the read-only view and the history do not give it away either, nor does the file link
        $this->getJson('/api/profile/show', $h)->assertOk()->assertDontSee('Hourly rate')->assertDontSee('Office Use')->assertDontSee('7766')->assertSee('Worker Info updated');
        $this->getJson('/api/profile/files/void_cheque_file', $h)->assertNotFound();

        // sending them anyway changes nothing
        $this->post('/api/profile/update', ['officeUse' => ['wage' => '99'], 'workerInfo' => ['city' => 'Edmonton', 'sign_in_email' => 'x@y.test'], 'bankDetails' => ['account_number' => '1', 'bank_name' => 'TD'],
            'tradesSafety' => ['certificates' => [['name' => 'A', 'file' => UploadedFile::fake()->create('c.pdf', 1)]]]], $h)->assertOk()->assertJsonPath('data.updated_fields', ['bankDetails.bank_name']);
        $p = EmployeeProfile::where('user_id', $user->id)->first();
        $this->assertSame(['26', 'Calgary', '99887766', 'TD', 'w@x.test', 0], [$p->wage, $p->city, $p->account_number, $p->bank_name, $user->fresh()->email, $user->certificates()->count()]);

        // the panel itself still has everything
        $this->page($user, 'office')->assertOk()->assertSee('Hourly rate');
        $plain = User::factory()->permitted(['users.view'])->create();
        $this->actingAs($plain)->put(route('admin.settings.profile-api.update'), ['known' => $all])->assertForbidden();

        // everything off is possible too
        $this->actingAs($admin)->put(route('admin.settings.profile-api.update'), ['known' => $all]);
        $this->getJson('/api/profile/form', $h)->assertOk()->assertJsonPath('data.form.tabs', []);
        $this->get(route('admin.settings.profile-api'))->assertOk();
    }

    public function test_profile_api_page_needs_the_hr_permission(): void
    {
        $this->admin();
        $plain = User::factory()->permitted(['users.view'])->create();
        $this->actingAs($plain)->get(route('admin.settings.profile-api'))->assertForbidden();
    }

    public function test_profile_api_page_has_a_phone_preview_that_uses_the_real_form(): void
    {
        $admin = $this->admin();
        $u = User::factory()->create(['name' => 'Preview Person']);
        EmployeeProfile::create(['user_id' => $u->id, 'first_name' => 'Zed']);

        $this->actingAs($admin)->get(route('admin.settings.profile-api'))->assertOk()->assertSee('Mobile preview')->assertSee('Preview Person');
        $this->getJson(route('admin.settings.profile-api.preview', $u))->assertOk()->assertJsonPath('name', 'Preview Person')
            ->assertJsonPath('form.tabs.0.sections.0.fields.0.value', 'Zed');
    }

    public function test_profile_api_page_has_its_own_permission(): void
    {
        $hr = User::factory()->permitted(['settings.hr'])->create();
        $this->actingAs($hr)->get(route('admin.settings.profile-api'))->assertForbidden();
        $this->get(route('admin.settings.hr'))->assertOk()->assertDontSee(route('admin.settings.profile-api'));

        $api = User::factory()->permitted(['settings.profile_api'])->create();
        $this->actingAs($api)->get(route('admin.settings.profile-api'))->assertOk();
        $this->get(route('admin.settings.hr'))->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.users.edit', $hr))->assertOk()->assertSee('settings.profile_api')->assertSee('Profile API (what the app shows)');
    }

    public function test_approved_by_is_chosen_from_the_users_without_master_admins(): void
    {
        $admin = $this->admin();
        $boss = User::factory()->create(['name' => 'Bilal Boss']);
        $worker = User::factory()->create();
        $h = ['Authorization' => 'Bearer '.$this->appToken($worker)];
        $field = fn () => collect($this->getJson('/api/profile/form', $h)->assertOk()->json('data.form.tabs'))
            ->flatMap(fn ($t) => $t['sections'])->flatMap(fn ($s) => $s['fields'])->firstWhere('key', 'approved_by');

        $f = $field();
        $this->assertSame('select', $f['type']);
        $this->assertContains(['value' => (string) $boss->id, 'label' => 'Bilal Boss'], $f['options']);
        $this->assertNotContains((string) $admin->id, array_column($f['options'], 'value'));

        $this->postJson('/api/profile/update', ['tradesSafety' => ['approved_by' => $admin->id]], $h)->assertStatus(422);
        $this->postJson('/api/profile/update', ['tradesSafety' => ['approved_by' => $boss->id]], $h)->assertOk();
        $this->assertSame((string) $boss->id, $field()['value']);
        $this->getJson('/api/profile/show', $h)->assertOk()->assertJsonFragment(['key' => 'approved_by', 'label' => 'Approved by', 'value' => 'Bilal Boss']);

        // A name typed in earlier stays until another person is chosen.
        $worker->employeeProfile()->update(['approved_by' => '7 Kamran']);
        $this->assertContains(['value' => '7 Kamran', 'label' => '7 Kamran'], $field()['options']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin);
        $this->save($worker, 'trades', ['approved_by' => '7 Kamran', 'experience_years' => '4'])->assertSessionHasNoErrors();
        $this->assertSame('7 Kamran', $worker->employeeProfile()->first()->approved_by);
        $this->save($worker, 'trades', ['approved_by' => $boss->id])->assertSessionHasNoErrors();
        $this->assertSame((string) $boss->id, (string) $worker->employeeProfile()->first()->approved_by);
    }
}
