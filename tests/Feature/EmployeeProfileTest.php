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

    public function test_users_list_links_to_the_profile_and_the_page_opens(): void
    {
        $admin = $this->admin();
        $guard = User::factory()->create(['name' => 'Playstore Dev']);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee(route('admin.users.profile', $guard), false);
        $this->get(route('admin.users.profile', $guard))->assertOk()
            ->assertSee('Playstore Dev')->assertSee('Personal &amp; contact details', false)->assertSee('Banking information')
            ->assertSee('Licenses &amp; certifications', false)->assertSee('Pay slips')->assertSee('Policies status')->assertSee('Tax documents')->assertSee('Orientation quiz attempts');
    }

    public function test_every_section_saves_and_sensitive_values_are_stored_encrypted(): void
    {
        $admin = $this->admin();
        $guard = User::factory()->create();
        $this->actingAs($admin);

        $this->put(route('admin.users.profile.section', [$guard, 'personal']), ['first_name' => 'Play', 'last_name' => 'Store', 'dob' => '2001-01-03', 'sin' => '123-456-789', 'personal_email' => 'p@x.test', 'city' => 'Calgary'])->assertSessionHasNoErrors();
        $this->put(route('admin.users.profile.section', [$guard, 'emergency']), ['emergency_contact_name' => 'Channing', 'emergency_contact_phone' => '123456789']);
        $this->put(route('admin.users.profile.section', [$guard, 'office']), ['employment_type' => 'Part Time', 'start_date' => '2026-12-17', 'job_position' => 'Guard', 'wage' => '$18/hr']);
        $this->put(route('admin.users.profile.section', [$guard, 'availability']), ['availability_date' => '2026-12-17', 'willing_hours' => '40']);
        $this->put(route('admin.users.profile.section', [$guard, 'banking']), ['bank_name' => 'RBC', 'account_number' => '99887766', 'void_cheque_file' => UploadedFile::fake()->create('cheque.pdf', 40)])->assertSessionHasNoErrors();
        $this->put(route('admin.users.profile.section', [$guard, 'licenses']), ['security_license_number' => 'SL-1', 'security_license_expiry' => '2026-12-16', 'first_aid_training' => 'Trained / Active', 'security_license_file' => UploadedFile::fake()->image('lic.jpg')])->assertSessionHasNoErrors();
        $this->put(route('admin.users.profile.section', [$guard, 'offer']), ['offer_job_title' => 'Guard', 'offer_salary' => '$20', 'offer_description' => 'Welcome aboard']);

        $p = EmployeeProfile::where('user_id', $guard->id)->firstOrFail();
        $this->assertSame('Play', $p->first_name);
        $this->assertSame('123-456-789', $p->sin);
        $this->assertSame('99887766', $p->account_number);
        $this->assertSame('2001-01-03', $p->dob->toDateString());
        $this->assertSame('Part Time', $p->employment_type);
        $this->assertNotSame('123-456-789', DB::table('employee_profiles')->where('user_id', $guard->id)->value('sin'));
        $this->assertNotSame('99887766', DB::table('employee_profiles')->where('user_id', $guard->id)->value('account_number'));
        Storage::assertExists($p->void_cheque_file);

        // values come back in the form, files download, and a file can be removed
        $this->get(route('admin.users.profile', $guard))->assertSee('Calgary')->assertSee('RBC')->assertSee('Channing');
        $this->get(route('admin.users.profile.file', [$guard, 'security_license_file']))->assertOk();
        $file = $p->security_license_file;
        $this->put(route('admin.users.profile.section', [$guard, 'licenses']), ['security_license_number' => 'SL-1', 'remove_security_license_file' => 1]);
        $this->assertNull($p->fresh()->security_license_file);
        Storage::assertMissing($file);

        $this->put(route('admin.users.profile.section', [$guard, 'office']), ['employment_type' => 'Bogus'])->assertSessionHasErrors('employment_type');
        $this->put(route('admin.users.profile.section', [$guard, 'nonsense']), [])->assertNotFound();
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
        $this->get(route('admin.users.profile', $guard))->assertSee('October 2026');
        $this->get(route('admin.users.profile.payslips.show', [$guard, $slip]))->assertOk();
        $this->post(route('admin.users.profile.payslips.store', $guard), ['month' => 13, 'year' => 2026])->assertSessionHasErrors(['month', 'file']);

        // policy sign / undo
        $this->get(route('admin.users.profile', $guard))->assertSee('Pending');
        $this->post(route('admin.users.profile.policies.sign', [$guard, $policy]), ['signed_on' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14', PolicySignature::firstOrFail()->signed_on->toDateString());
        $this->get(route('admin.users.profile', $guard))->assertSee('Signed on 14 Dec 2026');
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
        $this->get(route('admin.users.profile', $guard))->assertSee('NEW HIRE ORIENTATION EXAM')->assertSee('Score: 100%')->assertSee('Passed');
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
        $fields = collect($form['sections'])->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertSame('Sara', $fields['first_name']['value']);
        $this->assertSame('123 456 789', $fields['sin']['value']);
        $this->assertNull($fields['city']['value']);
        $this->assertFalse($fields['city']['filled']);
        $this->assertFalse($fields['wage']['editable']);

        $this->postJson('/api/profile/form', ['city' => 'Lahore', 'dob' => '1995-04-12', 'wage' => '99/hr', 'unable_days' => ''], $h)
            ->assertOk()->assertJsonPath('message', 'Profile saved.');
        $p = EmployeeProfile::where('user_id', $user->id)->first();
        $this->assertSame('Lahore', $p->city);
        $this->assertSame('1995-04-12', $p->dob->format('Y-m-d'));
        $this->assertSame('Sara', $p->first_name);   // not sent → untouched
        $this->assertNull($p->wage);                  // read-only section ignored

        $this->postJson('/api/profile/form', ['personal_email' => 'nope'], $h)->assertStatus(422);

        Storage::fake();
        $this->post('/api/profile/form', ['security_license_file' => UploadedFile::fake()->create('l.pdf', 50, 'application/pdf')], $h + ['Accept' => 'application/json'])->assertOk();
        $url = collect($this->getJson('/api/profile/form', $h)->json('data.form.sections'))->flatMap(fn ($s) => $s['fields'])->firstWhere('key', 'security_license_file')['value']['url'];
        $this->get($url, $h)->assertOk();
        // another user cannot read it
        $other = User::factory()->create();
        $this->getJson('/api/profile/files/security_license_file', ['Authorization' => 'Bearer '.$this->appToken($other)])->assertNotFound();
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

        $fields = collect($this->getJson('/api/profile/form', $h)->json('data.form.sections'))->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertSame('O+', $fields['blood_group']['value']);
        $this->assertSame('date', $fields['visa_expiry']['type']);
        $this->assertTrue($fields['blood_group']['detected']);
        $this->postJson("/api/profile/form", ["visa_expiry" => "2030-01-02"], $h)->assertOk();
        $this->assertSame('2030-01-02', substr((string) DB::table('employee_profiles')->where('user_id', $user->id)->first()->visa_expiry, 0, 10));

        $this->actingAs($admin)->get(route('admin.settings.profile-api'))->assertOk()->assertSee('blood_group')->assertSee('visa_expiry')->assertSee('2 new columns');
        $this->get(route('admin.users.profile', $user))->assertOk()->assertSee('More details')->assertSee('Blood Group');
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
            ->assertJsonPath('form.sections.0.fields.0.value', 'Zed');
    }
}
