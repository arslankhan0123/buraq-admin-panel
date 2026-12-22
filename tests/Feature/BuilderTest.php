<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DynamicForm;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        $this->seed();

        return User::where('email', 'admin@buraq.test')->firstOrFail();
    }

    protected function makeForm(array $fieldOverrides = []): DynamicForm
    {
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Visit form', 'status' => 'active']);
        $form->fields()->create(array_merge([
            'key' => 'assignee', 'label' => 'Assign to', 'type' => 'select', 'required' => true,
            'options_source' => 'module', 'source_module' => 'users', 'only_active' => true, 'sort_order' => 0,
        ], $fieldOverrides));
        $form->fields()->create(['key' => 'note', 'label' => 'Note', 'type' => 'text', 'sort_order' => 1]);

        return $form->load('fields');
    }

    public function test_module_dropdown_shows_users_added_later_without_editing_the_form(): void
    {
        $admin = $this->admin();
        $form = $this->makeForm();

        User::factory()->create(['name' => 'Hidden Boss', 'role' => User::ROLE_MASTER, 'status' => 'active']);
        User::factory()->create(['name' => 'Existing Esa', 'status' => 'active']);

        // everybody except master admins is offered
        $this->actingAs($admin)->get(route('admin.forms.show', $form))->assertOk()->assertSee('Existing Esa')->assertDontSee('Hidden Boss')->assertDontSee('Newcomer Nadia');

        User::factory()->create(['name' => 'Newcomer Nadia', 'status' => 'active']);
        User::factory()->create(['name' => 'Sleeping Sam', 'status' => 'inactive']);

        $this->get(route('admin.forms.show', $form))->assertSee('Newcomer Nadia')->assertDontSee('Sleeping Sam')->assertDontSee('Hidden Boss');
    }

    public function test_form_submission_is_validated_and_stored(): void
    {
        $admin = $this->admin();
        $form = $this->makeForm();
        $other = User::factory()->create(['status' => 'active']);

        $this->actingAs($admin)->post(route('admin.forms.submit', $form), ['data' => []])->assertSessionHasErrors('data.assignee');
        $this->post(route('admin.forms.submit', $form), ['data' => ['assignee' => '999999']])->assertSessionHasErrors('data.assignee');
        $this->assertSame(0, $form->submissions()->count());

        $this->post(route('admin.forms.submit', $form), ['data' => ['assignee' => (string) $other->id, 'note' => 'ok']])->assertRedirect();
        $this->assertSame(1, $form->submissions()->count());

        $this->get(route('admin.forms.submissions', $form))->assertOk()->assertSee($other->name);
        $this->assertStringContainsString($other->name, $this->get(route('admin.forms.submissions.export', $form))->assertOk()->streamedContent());
    }

    public function test_answers_show_the_current_name_of_the_picked_record(): void
    {
        $admin = $this->admin();
        $form = $this->makeForm();
        $user = User::factory()->create(['name' => 'Old Name', 'status' => 'active']);
        $form->submissions()->create(['user_id' => $admin->id, 'data' => ['assignee' => (string) $user->id]]);

        $user->update(['name' => 'Renamed Person', 'status' => 'inactive']);

        $this->actingAs($admin)->get(route('admin.forms.submissions', $form))->assertSee('Renamed Person');
    }

    public function test_building_a_form_with_static_and_module_dropdowns(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.forms.store'), [
            'name' => 'Inspection', 'status' => 'active',
            'fields' => [
                ['label' => 'Company', 'type' => 'select', 'required' => 1, 'options_source' => 'module', 'source_module' => 'companies', 'only_active' => 1],
                ['label' => 'Result', 'type' => 'select', 'options_source' => 'static', 'options_text' => "Pass\nfail|Failed"],
                ['label' => 'Result', 'type' => 'text'],
            ],
        ])->assertRedirect(route('admin.forms.index'));

        $form = DynamicForm::with('fields')->firstOrFail();
        $this->assertSame(['company', 'result', 'result_2'], $form->fields->pluck('key')->all());
        $this->assertSame([['value' => 'Pass', 'label' => 'Pass'], ['value' => 'fail', 'label' => 'Failed']], $form->fields[1]->options);

        // Editing with the same label keeps the key.
        $id = $form->fields[0]->id;
        $this->put(route('admin.forms.update', $form), [
            'name' => 'Inspection v2', 'status' => 'active',
            'fields' => [['id' => $id, 'label' => 'Company', 'type' => 'select', 'options_source' => 'module', 'source_module' => 'companies']],
        ])->assertRedirect();
        $this->assertSame(['company'], $form->fresh()->fields->pluck('key')->all());
    }

    public function test_builder_rejects_a_dropdown_without_options_and_a_report_without_columns(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.forms.store'), [
            'name' => 'Bad', 'status' => 'active',
            'fields' => [['label' => 'Pick', 'type' => 'select', 'options_source' => 'static', 'options_text' => '']],
        ])->assertSessionHasErrors('fields.0.options_text');

        $this->post(route('admin.reports.store'), ['name' => 'Bad', 'status' => 'active', 'kind' => 'data', 'data_source' => 'users', 'columns' => []])
            ->assertSessionHasErrors('columns');
        $this->assertSame(0, DynamicForm::count());
    }

    public function test_report_filters_with_live_dropdown_and_csv_export(): void
    {
        $admin = $this->admin();
        $a = Company::create(['name' => 'Alpha Co', 'status' => 'active']);
        $b = Company::create(['name' => 'Beta Co', 'status' => 'active']);
        Site::create(['company_id' => $a->id, 'name' => 'Alpha Yard', 'status' => 'active']);
        Site::create(['company_id' => $b->id, 'name' => 'Beta Depot', 'status' => 'active']);

        $this->actingAs($admin)->post(route('admin.reports.store'), [
            'name' => 'Sites report', 'status' => 'active', 'kind' => 'data', 'data_source' => 'sites',
            'columns' => ['name', 'company_id', 'status'],
            'fields' => [
                ['label' => 'Company', 'type' => 'select', 'filter_column' => 'company_id', 'filter_operator' => 'eq'],
                ['label' => 'Name', 'type' => 'text', 'filter_column' => 'name', 'filter_operator' => 'like'],
            ],
        ])->assertRedirect(route('admin.reports.index'));

        $report = DynamicForm::where('type', 'report')->firstOrFail();
        $this->assertSame('companies', $report->fields[0]->source_module);

        $this->get(route('admin.reports.show', $report))->assertSee('Alpha Yard')->assertSee('Beta Depot');
        $this->get(route('admin.reports.show', ['dynamic' => $report, 'f' => ['company' => $a->id]]))
            ->assertSee('Alpha Yard')->assertDontSee('Beta Depot');
        $this->get(route('admin.reports.show', ['dynamic' => $report, 'f' => ['name' => 'depot']]))
            ->assertSee('Beta Depot')->assertDontSee('Alpha Yard');

        // A company added later appears in the filter dropdown by itself.
        Company::create(['name' => 'Gamma Co', 'status' => 'active']);
        $this->get(route('admin.reports.show', $report))->assertSee('Gamma Co');

        $csv = $this->get(route('admin.reports.export', ['dynamic' => $report, 'f' => ['company' => $b->id]]));
        $csv->assertOk()->assertDownload();
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Beta Depot', $content);
        $this->assertStringContainsString('Beta Co', $content); // company shown by name, not id
        $this->assertStringNotContainsString('Alpha Yard', $content);

        $this->get(route('admin.reports.show', ['dynamic' => $report, 'f' => ['company' => '99999']]))->assertSee('is invalid');
    }

    public function test_required_report_filter_blocks_the_run_until_filled(): void
    {
        $admin = $this->admin();
        $report = DynamicForm::create(['type' => 'report', 'name' => 'Users', 'data_source' => 'users', 'columns' => ['name', 'email'], 'status' => 'active']);
        $report->fields()->create(['key' => 'role', 'label' => 'Role', 'type' => 'select', 'required' => true, 'filter_column' => 'role', 'filter_operator' => 'eq',
            'options' => [['value' => 'staff', 'label' => 'Staff']], 'sort_order' => 0]);

        $this->actingAs($admin)->get(route('admin.reports.show', $report))->assertSee('Fill in the filters')->assertDontSee($admin->email);
        $this->get(route('admin.reports.show', ['dynamic' => $report, 'f' => ['role' => 'staff']]))->assertDontSee($admin->email);
        $this->get(route('admin.reports.show', ['dynamic' => $report, 'f' => ['role' => '']]))->assertSee('required');
    }

    public function test_permissions_control_the_builders(): void
    {
        $this->seed();
        $form = $this->makeForm();
        $staff = User::factory()->permitted(['forms.view', 'forms.fill'])->create();

        $this->actingAs($staff)->get(route('admin.forms.index'))->assertOk();
        $this->get(route('admin.forms.show', $form))->assertOk();
        $this->get(route('admin.forms.create'))->assertForbidden();
        $this->get(route('admin.forms.edit', $form))->assertForbidden();
        $this->get(route('admin.forms.submissions', $form))->assertForbidden();
        $this->get(route('admin.reports.index'))->assertForbidden();
        $this->delete(route('admin.forms.destroy', $form))->assertForbidden();

        // Inactive forms are hidden from people who cannot edit.
        $form->update(['status' => 'inactive']);
        $this->get(route('admin.forms.show', $form))->assertNotFound();
        $this->post(route('admin.forms.submit', $form), ['data' => []])->assertNotFound();
    }

    public function test_a_report_cannot_be_opened_through_the_forms_routes(): void
    {
        $admin = $this->admin();
        $report = DynamicForm::create(['type' => 'report', 'name' => 'R', 'data_source' => 'users', 'columns' => ['name'], 'status' => 'active']);

        $this->actingAs($admin)->get(route('admin.forms.show', $report))->assertNotFound();
        $this->get(route('admin.forms.edit', $report))->assertNotFound();
    }

    public function test_deleting_a_form_removes_its_fields_and_submissions(): void
    {
        $admin = $this->admin();
        $form = $this->makeForm();
        $form->submissions()->create(['user_id' => $admin->id, 'data' => ['note' => 'x']]);

        $this->actingAs($admin)->delete(route('admin.forms.destroy', $form))->assertRedirect();
        $this->assertDatabaseCount('dynamic_fields', 0);
        $this->assertDatabaseCount('dynamic_submissions', 0);
    }

    public function test_mobile_api_lists_forms_with_live_options_and_accepts_submissions(): void
    {
        $this->seed();
        $form = $this->makeForm();
        $staff = User::factory()->create(['password' => 'pass-12345']);
        $token = $this->postJson('/api/login', ['email' => $staff->email, 'password' => 'pass-12345', 'device_name' => 'test'])->json('data.token');
        $h = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/forms', $h)->assertOk()->assertJsonPath('data.forms.0.name', 'Visit form')->assertJsonPath('data.count', 1);

        $before = collect($this->getJson("/api/forms/{$form->id}", $h)->assertOk()->json('data.form.fields.0.options'))->pluck('label');
        User::factory()->create(['name' => 'Brand New Person', 'status' => 'active']);
        $after = collect($this->getJson("/api/forms/{$form->id}", $h)->json('data.form.fields.0.options'))->pluck('label');
        $this->assertFalse($before->contains('Brand New Person'));
        $this->assertTrue($after->contains('Brand New Person'));

        $this->postJson("/api/forms/{$form->id}/submissions", ['data' => []], $h)->assertStatus(422);
        $id = (string) $staff->id;
        $this->postJson("/api/forms/{$form->id}/submissions", ['data' => ['assignee' => $id]], $h)->assertCreated();
        $this->assertSame(1, $form->submissions()->count());

        // The API has no permissions: this user has no role rights at all and still sees reports.
        $this->getJson('/api/reports', $h)->assertOk(); // the API has no permissions: any signed-in user
    }

    public function test_mobile_api_runs_a_report(): void
    {
        $this->seed();
        $report = DynamicForm::create(['type' => 'report', 'name' => 'Users', 'data_source' => 'users', 'columns' => ['name', 'role'], 'status' => 'active']);
        $report->fields()->create(['key' => 'role', 'label' => 'Role', 'type' => 'select', 'filter_column' => 'role', 'filter_operator' => 'eq',
            'options' => [['value' => 'staff', 'label' => 'Staff'], ['value' => 'master_admin', 'label' => 'Master admin']], 'sort_order' => 0]);
        User::factory()->create(['name' => 'Plain Pat', 'role' => 'staff']);
        $token = $this->postJson('/api/login', ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])->json('data.token');

        // master admins never appear in report results, whatever the filter
        $this->getJson("/api/reports/{$report->id}/run?f[role]=master_admin", ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('data.count', 0);
        $res = $this->getJson("/api/reports/{$report->id}/run?f[role]=staff", ['Authorization' => 'Bearer '.$token])->assertOk();
        $res->assertJsonPath('data.rows.0.role', 'staff')->assertJsonPath('data.count', 1)->assertJsonPath('data.report.name', 'Users')->assertJsonPath('data.pagination.total', 1);
        $this->getJson("/api/reports/{$report->id}/run?f[role]=bogus", ['Authorization' => 'Bearer '.$token])->assertStatus(422);
    }

    public function test_builder_pages_render(): void
    {
        $admin = $this->admin();
        $form = $this->makeForm();
        $report = DynamicForm::create(['type' => 'report', 'name' => 'R', 'data_source' => 'sites', 'columns' => ['name'], 'status' => 'active']);
        $report->fields()->create(['key' => 'company', 'label' => 'Company', 'type' => 'select', 'filter_column' => 'company_id', 'filter_operator' => 'eq', 'options_source' => 'module', 'source_module' => 'companies', 'sort_order' => 0]);

        $this->actingAs($admin);
        foreach (['admin.forms.index', 'admin.forms.create', 'admin.reports.index', 'admin.reports.create'] as $r) {
            $this->get(route($r))->assertOk();
        }
        $this->get(route('admin.reports.create', ['kind' => 'data']))->assertOk()->assertSee('Report on');
        $this->get(route('admin.forms.edit', $form))->assertOk()->assertSee('Assign to');
        $this->get(route('admin.reports.edit', $report))->assertOk()->assertSee('company_id');
        $this->get(route('admin.forms.submissions', $form))->assertOk();
    }

    public function test_file_upload_input_stores_privately_and_downloads_for_authorised_users(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Docs', 'status' => 'active']);
        $form->fields()->create(['key' => 'cnic', 'label' => 'CNIC copy', 'type' => 'file', 'required' => true, 'sort_order' => 0]);

        $this->actingAs($admin)->get(route('admin.forms.show', $form))->assertOk()->assertSee('type="file"', false)->assertSee('multipart/form-data', false);

        // required, wrong type, too big
        $this->post(route('admin.forms.submit', $form), ['data' => []])->assertSessionHasErrors('data.cnic');
        $this->post(route('admin.forms.submit', $form), ['data' => ['cnic' => UploadedFile::fake()->create('run.php', 10)]])->assertSessionHasErrors('data.cnic');
        $this->post(route('admin.forms.submit', $form), ['data' => ['cnic' => UploadedFile::fake()->create('big.pdf', 20000)]])->assertSessionHasErrors('data.cnic');
        $this->assertSame(0, $form->submissions()->count());

        $this->post(route('admin.forms.submit', $form), ['data' => ['cnic' => UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf')]])->assertRedirect();
        $sub = $form->submissions()->firstOrFail();
        $path = $sub->data['cnic']['path'];
        $this->assertSame('scan.pdf', $sub->data['cnic']['name']);
        Storage::disk('local')->assertExists($path);

        $this->get(route('admin.forms.submissions', $form))->assertSee('scan.pdf');
        $this->get(route('admin.forms.submissions.file', [$form, $sub, 'cnic']))->assertOk()->assertDownload('scan.pdf');
        $this->get(route('admin.forms.submissions.file', [$form, $sub, 'nope']))->assertNotFound();

        // Detail page, with the file opened inline for images/PDFs.
        $this->get(route('admin.forms.submissions.show', [$form, $sub]))->assertOk()->assertSee('scan.pdf')->assertSee('CNIC copy')->assertSee('inline=1', false);
        $this->get(route('admin.forms.submissions.file', [$form, $sub, 'cnic']).'?inline=1')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Users without the "see submissions" permission cannot download it.
        $staff = User::factory()->permitted(['forms.view', 'forms.fill'])->create();
        $this->actingAs($staff)->get(route('admin.forms.submissions.file', [$form, $sub, 'cnic']))->assertForbidden();
        $this->get(route('admin.forms.submissions.show', [$form, $sub]))->assertForbidden();

        // Deleting the answer removes the file; deleting the form removes the rest.
        $this->actingAs($admin)->delete(route('admin.forms.submissions.destroy', [$form, $sub]))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_mobile_api_accepts_a_file_upload(): void
    {
        Storage::fake('local');
        $this->seed();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Docs', 'status' => 'active']);
        $form->fields()->create(['key' => 'photo', 'label' => 'Photo', 'type' => 'file', 'sort_order' => 0]);
        $token = $this->postJson('/api/login', ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])->json('data.token');

        $this->post("/api/forms/{$form->id}/submissions", ['data' => ['photo' => UploadedFile::fake()->image('site.jpg')]],
            ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertCreated();
        $this->assertSame('site.jpg', $form->submissions()->first()->data['photo']['name']);
    }

    public function test_file_input_can_be_single_or_multiple_and_all_files_are_stored(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        // The builder saves the choice (only for file inputs).
        $this->actingAs($admin)->post(route('admin.forms.store'), [
            'name' => 'Photos', 'status' => 'active', 'kind' => 'fill',
            'fields' => [
                ['label' => 'Cover', 'type' => 'file', 'multiple' => 0],
                ['label' => 'Gallery', 'type' => 'file', 'multiple' => 1],
                ['label' => 'Note', 'type' => 'text', 'multiple' => 1],
            ],
        ])->assertRedirect();
        $form = DynamicForm::where('name', 'Photos')->firstOrFail();
        $this->assertSame([false, true, false], $form->fields->pluck('multiple')->all());
        $this->get(route('admin.forms.edit', $form))->assertOk()->assertSee('Multiple files', false);
        $this->get(route('admin.forms.show', $form))->assertOk()->assertSee('name="data[gallery][]"', false)->assertSee('multiple', false);

        // Several files in one answer; each is checked.
        $this->post(route('admin.forms.submit', $form), ['data' => [
            'gallery' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->create('run.php', 5)],
        ]])->assertSessionHasErrors('data.gallery.1');
        $this->post(route('admin.forms.submit', $form), ['data' => [
            'gallery' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 11)),
        ]])->assertSessionHasErrors('data.gallery');
        // A single input does not accept a list.
        $this->post(route('admin.forms.submit', $form), ['data' => ['cover' => [UploadedFile::fake()->image('a.jpg')]]])->assertSessionHasErrors('data.cover');
        $this->assertSame(0, $form->submissions()->count());

        $this->post(route('admin.forms.submit', $form), ['data' => [
            'cover' => UploadedFile::fake()->image('cover.png'),
            'gallery' => [UploadedFile::fake()->image('one.jpg'), UploadedFile::fake()->image('two.jpg'), UploadedFile::fake()->create('plan.pdf', 20, 'application/pdf')],
        ]])->assertRedirect();

        $sub = $form->submissions()->firstOrFail();
        $this->assertSame('cover.png', $sub->data['cover']['name']);                               // single: one file
        $this->assertSame(['one.jpg', 'two.jpg', 'plan.pdf'], array_column($sub->data['gallery'], 'name')); // multiple: a list
        foreach ($sub->data['gallery'] as $file) {
            Storage::disk('local')->assertExists($file['path']);
        }

        // List, detail and per-file download.
        $this->get(route('admin.forms.submissions', $form))->assertOk()->assertSee('3 files');
        $this->get(route('admin.forms.submissions.show', [$form, $sub]))->assertOk()->assertSee('one.jpg')->assertSee('two.jpg')->assertSee('plan.pdf')->assertSee('i=2', false);
        $url = route('admin.forms.submissions.file', [$form, $sub, 'gallery']);
        $this->get($url)->assertOk()->assertDownload('one.jpg');
        $this->get($url.'?i=2')->assertOk()->assertDownload('plan.pdf');
        $this->get($url.'?i=1&inline=1')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($url.'?i=3')->assertNotFound();
        $this->get(route('admin.forms.submissions.export', $form))->assertOk();

        // A single file sent to a multiple input still works (a list of one).
        $this->post(route('admin.forms.submit', $form), ['data' => ['gallery' => UploadedFile::fake()->image('solo.jpg')]])->assertRedirect();
        $this->assertSame(['solo.jpg'], array_column($form->submissions()->latest('id')->first()->data['gallery'], 'name'));

        // Switching an input between single and multiple keeps old answers readable.
        $form->fields()->where('key', 'gallery')->update(['multiple' => false]);
        $this->get(route('admin.forms.submissions.show', [$form, $sub]))->assertOk()->assertSee('two.jpg');

        // Deleting the answer removes every file.
        $paths = array_column($sub->data['gallery'], 'path');
        $this->delete(route('admin.forms.submissions.destroy', [$form, $sub]))->assertRedirect();
        foreach ($paths as $path) {
            Storage::disk('local')->assertMissing($path);
        }
    }

    public function test_mobile_api_accepts_multiple_files_and_reports_the_flag(): void
    {
        Storage::fake('local');
        $this->seed();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Docs', 'status' => 'active']);
        $form->fields()->create(['key' => 'photos', 'label' => 'Photos', 'type' => 'file', 'multiple' => true, 'required' => true, 'sort_order' => 0]);
        $form->fields()->create(['key' => 'cover', 'label' => 'Cover', 'type' => 'file', 'sort_order' => 1]);
        $token = $this->postJson('/api/login', ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])->json('data.token');
        $h = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        $fields = $this->getJson("/api/forms/{$form->id}", $h)->assertOk()->json('data.form.fields');
        $this->assertTrue($fields[0]['multiple']);
        $this->assertFalse($fields[1]['multiple']);

        $this->post("/api/forms/{$form->id}/submissions", ['data' => ['photos' => []]], $h)->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->post("/api/forms/{$form->id}/submissions", ['data' => ['photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]]], $h)->assertCreated();
        $this->assertSame(['a.jpg', 'b.jpg'], array_column($form->submissions()->first()->data['photos'], 'name'));
    }

    public function test_multiple_entries_input_collects_many_rows_in_forms_and_reports(): void
    {
        $admin = $this->admin();

        foreach (['forms' => 'form', 'reports' => 'report'] as $module => $type) {
            $this->actingAs($admin)->post(route("admin.{$module}.store"), [
                'name' => "Shift {$type}", 'status' => 'active', 'kind' => 'fill',
                'fields' => [
                    ['label' => 'Guard', 'type' => 'text'],
                    ['label' => 'Patrol Entries', 'type' => 'group', 'required' => 1, 'multiple' => 1, 'columns' => [
                        ['label' => 'Time Range', 'type' => 'text', 'required' => 1],
                        ['label' => 'Summary', 'type' => 'textarea'],
                        ['label' => 'Status', 'type' => 'select', 'options_text' => "ok|All good\nissue|Issue found"],
                    ]],
                ],
            ])->assertRedirect()->assertSessionHasNoErrors();

            $form = DynamicForm::where('name', "Shift {$type}")->firstOrFail();
            $group = $form->fields->firstWhere('key', 'patrol_entries');
            $this->assertSame('group', $group->type);
            $this->assertSame(['time_range', 'summary', 'status'], array_column($group->columns, 'key'));

            // The fill page has the entry editor; the builder remembers the columns.
            $this->get(route("admin.{$module}.show", $form))->assertOk()->assertSee('data-add-entry', false)->assertSee('data[patrol_entries][0][time_range]', false)->assertSee('Time Range');
            $this->get(route("admin.{$module}.edit", $form))->assertOk()->assertSee('Summary');

            // Required: at least one real entry (an all-blank row does not count); each row's own required columns.
            $this->post(route("admin.{$module}.submit", $form), ['data' => ['guard' => 'Ijaz', 'patrol_entries' => [['time_range' => '', 'summary' => '']]]])->assertSessionHasErrors('data.patrol_entries');
            $this->post(route("admin.{$module}.submit", $form), ['data' => ['patrol_entries' => [['summary' => 'no time given']]]])->assertSessionHasErrors('data.patrol_entries.0.time_range');
            $this->post(route("admin.{$module}.submit", $form), ['data' => ['patrol_entries' => [['time_range' => '19:00-20:00', 'status' => 'bogus']]]])->assertSessionHasErrors('data.patrol_entries.0.status');
            $this->assertSame(0, $form->submissions()->count());

            $this->post(route("admin.{$module}.submit", $form), ['data' => ['guard' => 'Ijaz', 'patrol_entries' => [
                ['time_range' => '19:00-20:00', 'summary' => 'patrol completed', 'status' => 'ok', 'ignored' => 'x'],
                ['time_range' => '', 'summary' => '', 'status' => ''],                       // blank row is dropped
                ['time_range' => '20:00-21:00', 'summary' => "car at gate\nleft 20:40", 'status' => 'issue'],
            ]]])->assertRedirect();

            $sub = $form->submissions()->firstOrFail();
            $this->assertCount(2, $sub->data['patrol_entries']);
            $this->assertSame(['time_range' => '19:00-20:00', 'summary' => 'patrol completed', 'status' => 'ok'], $sub->data['patrol_entries'][0]);

            // List, detail, CSV.
            $this->get(route("admin.{$module}.submissions", $form))->assertOk()->assertSee('2 entries');
            $this->get(route("admin.{$module}.submissions.show", [$form, $sub]))->assertOk()->assertSee('Time Range')->assertSee('19:00-20:00')->assertSee('All good')->assertSee('Issue found')->assertSee('left 20:40');
            $csv = $this->get(route("admin.{$module}.submissions.export", $form))->streamedContent();
            $this->assertStringContainsString('19:00-20:00 · patrol completed · All good', $csv);
        }
    }

    public function test_renaming_a_column_moves_the_entries_already_collected(): void
    {
        $admin = $this->admin();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Rounds', 'status' => 'active']);
        $form->fields()->create(['key' => 'rounds', 'label' => 'Rounds', 'type' => 'group', 'multiple' => true, 'sort_order' => 0, 'columns' => [
            ['key' => 'time', 'label' => 'Time', 'type' => 'text', 'required' => false, 'options' => null],
            ['key' => 'notes', 'label' => 'Notes', 'type' => 'text', 'required' => false, 'options' => null],
        ]]);
        $form->submissions()->create(['user_id' => $admin->id, 'data' => ['rounds' => [['time' => '7pm', 'notes' => 'fine']]]]);
        $id = $form->fields()->first()->id;

        // "Notes" becomes "Summary" (uid = the old key); "Time" is untouched; one column is added.
        $this->actingAs($admin)->put(route('admin.forms.update', $form), ['name' => 'Rounds', 'status' => 'active', 'kind' => 'fill', 'fields' => [
            ['id' => $id, 'label' => 'Rounds', 'type' => 'group', 'columns' => [
                ['uid' => 'time', 'label' => 'Time', 'type' => 'text'],
                ['uid' => 'notes', 'label' => 'Summary', 'type' => 'text'],
                ['label' => 'Time', 'type' => 'number'],
            ]],
        ]])->assertSessionHasNoErrors();

        $field = $form->fields()->first();
        $this->assertSame(['time', 'summary', 'time_2'], array_column($field->columns, 'key'));
        $this->assertSame([['time' => '7pm', 'summary' => 'fine']], $form->submissions()->first()->data['rounds']);

        // A group needs columns, and a dropdown column needs options.
        $this->put(route('admin.forms.update', $form), ['name' => 'Rounds', 'status' => 'active', 'kind' => 'fill', 'fields' => [['id' => $id, 'label' => 'Rounds', 'type' => 'group']]])
            ->assertSessionHasErrors('fields.0.columns');
        $this->put(route('admin.forms.update', $form), ['name' => 'Rounds', 'status' => 'active', 'kind' => 'fill', 'fields' => [['id' => $id, 'label' => 'Rounds', 'type' => 'group', 'columns' => [['label' => 'Kind', 'type' => 'select']]]]])
            ->assertSessionHasErrors('fields.0.columns.0.options_text');
    }

    public function test_mobile_api_sends_and_receives_multiple_entries(): void
    {
        $this->seed();
        $form = DynamicForm::create(['type' => 'report', 'name' => 'Daily Shift', 'status' => 'active']);
        $form->fields()->create(['key' => 'patrol', 'label' => 'Patrol', 'type' => 'group', 'required' => true, 'multiple' => true, 'sort_order' => 0, 'columns' => [
            ['key' => 'time_range', 'label' => 'Time range', 'type' => 'text', 'required' => true, 'options' => null],
            ['key' => 'count', 'label' => 'Count', 'type' => 'number', 'required' => false, 'options' => null],
            ['key' => 'at', 'label' => 'At', 'type' => 'time', 'required' => false, 'options' => null],
        ]]);
        $token = $this->postJson('/api/login', ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])->json('data.token');
        $h = ['Authorization' => 'Bearer '.$token];

        $field = $this->getJson("/api/reports/{$form->id}", $h)->assertOk()->json('data.report.fields.0');
        $this->assertSame('group', $field['type']);
        $this->assertSame(['time_range', 'count', 'at'], array_column($field['columns'], 'key'));

        $this->postJson("/api/reports/{$form->id}/submissions", ['data' => ['patrol' => []]], $h)->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->postJson("/api/reports/{$form->id}/submissions", ['data' => ['patrol' => [['time_range' => 'x', 'at' => '25:99']]]], $h)->assertStatus(422)->assertJsonStructure(['errors' => ['data.patrol.0.at']]);

        // JSON
        $this->postJson("/api/reports/{$form->id}/submissions", ['data' => ['patrol' => [
            ['time_range' => '19:00-20:00', 'count' => '3', 'at' => '19:30'], ['time_range' => '20:00-21:00'],
        ]]], $h)->assertCreated();
        // form-data style (how Postman sends it)
        $this->post("/api/reports/{$form->id}/submissions", ['data' => ['patrol' => [['time_range' => '21:00-22:00', 'count' => '1']]]], $h + ['Accept' => 'application/json'])->assertCreated();

        $rows = $form->submissions()->orderBy('id')->get();
        $this->assertSame([['time_range' => '19:00-20:00', 'count' => 3, 'at' => '19:30'], ['time_range' => '20:00-21:00', 'count' => null, 'at' => null]], $rows[0]->data['patrol']);
        $this->assertSame('21:00-22:00', $rows[1]->data['patrol'][0]['time_range']);
    }

    public function test_a_single_entry_group_keeps_only_one_entry_and_no_add_button(): void
    {
        $admin = $this->admin();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'One', 'status' => 'active']);
        $form->fields()->create(['key' => 'shift', 'label' => 'Shift', 'type' => 'group', 'multiple' => false, 'sort_order' => 0, 'columns' => [
            ['key' => 'time_range', 'label' => 'Time range', 'type' => 'text', 'required' => false, 'options' => null],
            ['key' => 'summary', 'label' => 'Summary', 'type' => 'text', 'required' => false, 'options' => null],
        ]]);
        $this->actingAs($admin)->get(route('admin.forms.show', $form))->assertOk()->assertDontSee('btn-sm" data-add-entry', false);
        $this->post(route('admin.forms.submit', $form), ['data' => ['shift' => [['time_range' => '1', 'summary' => 'a'], ['time_range' => '2', 'summary' => 'b']]]])->assertSessionHasNoErrors();
        $this->assertSame([['time_range' => '1', 'summary' => 'a']], $form->submissions()->first()->data['shift']);

        // builder saves the choice
        $id = $form->fields()->first()->id;
        $this->put(route('admin.forms.update', $form), ['name' => 'One', 'status' => 'active', 'kind' => 'fill', 'fields' => [
            ['id' => $id, 'label' => 'Shift', 'type' => 'group', 'multiple' => 1, 'columns' => [['uid' => 'time_range', 'label' => 'Time range', 'type' => 'text']]],
        ]])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $form->fields()->first()->multiple);
    }

    public function test_key_follows_the_label_stays_unique_and_old_answers_follow_the_rename(): void
    {
        $admin = $this->admin();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'F', 'status' => 'active']);
        $city = $form->fields()->create(['key' => 'select_city', 'label' => 'Select City', 'type' => 'text', 'sort_order' => 0]);
        $site = $form->fields()->create(['key' => 'select_site', 'label' => 'Select Site', 'type' => 'text', 'sort_order' => 1]);
        $gone = $form->fields()->create(['key' => 'old', 'label' => 'Old', 'type' => 'text', 'sort_order' => 2]);
        $form->submissions()->create(['user_id' => $admin->id, 'data' => ['select_city' => 'Lahore', 'select_site' => 'Yard', 'old' => 'x']]);

        $this->actingAs($admin)->put(route('admin.forms.update', $form), [
            'name' => 'F', 'status' => 'active',
            'fields' => [
                // label renamed -> new key
                ['id' => $city->id, 'label' => 'City name', 'type' => 'text'],
                // same label as the first? no, but a brand-new input with an already used label gets a suffix
                ['id' => $site->id, 'label' => 'Select Site', 'type' => 'text'],
                ['label' => 'Select Site', 'type' => 'text'],
                ['label' => 'Old', 'type' => 'text'],
            ],
        ])->assertRedirect();

        $form->refresh();
        $this->assertSame(['city_name', 'select_site', 'select_site_2', 'old'], $form->fields->pluck('key')->all());
        $this->assertSame($site->id, $form->fields[1]->id); // edited in place
        $this->assertDatabaseMissing('dynamic_fields', ['id' => $gone->id]);

        $data = $form->submissions()->first()->data;
        $this->assertSame('Lahore', $data['city_name']);   // answer followed the rename
        $this->assertSame('Yard', $data['select_site']);
        $this->assertArrayNotHasKey('select_city', $data);
        $this->assertArrayNotHasKey('old', $data);           // the new "Old" input does not inherit the removed one's answer
    }

    public function test_inputs_can_swap_labels_without_a_key_clash(): void
    {
        $admin = $this->admin();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'F', 'status' => 'active']);
        $a = $form->fields()->create(['key' => 'alpha', 'label' => 'Alpha', 'type' => 'text', 'sort_order' => 0]);
        $b = $form->fields()->create(['key' => 'beta', 'label' => 'Beta', 'type' => 'text', 'sort_order' => 1]);
        $form->submissions()->create(['user_id' => $admin->id, 'data' => ['alpha' => 'A-answer', 'beta' => 'B-answer']]);

        $this->actingAs($admin)->put(route('admin.forms.update', $form), [
            'name' => 'F', 'status' => 'active',
            'fields' => [['id' => $a->id, 'label' => 'Beta', 'type' => 'text'], ['id' => $b->id, 'label' => 'Alpha', 'type' => 'text']],
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing(['alpha' => 'B-answer', 'beta' => 'A-answer'], $form->submissions()->first()->data);
    }

    public function test_report_form_is_built_filled_and_submitted_like_a_form(): void
    {
        $admin = $this->admin();

        // Build: no "kind" means a fillable report form.
        $this->actingAs($admin)->get(route('admin.reports.create'))->assertOk()->assertSee('Build a report form')->assertDontSee('Report on');
        $this->post(route('admin.reports.store'), [
            'name' => 'Daily site report', 'status' => 'active',
            'fields' => [
                ['label' => 'Site', 'type' => 'select', 'required' => 1, 'options_source' => 'module', 'source_module' => 'sites'],
                ['label' => 'Notes', 'type' => 'textarea'],
                ['label' => 'Photo', 'type' => 'file'],
            ],
        ])->assertRedirect(route('admin.reports.index'));

        $report = DynamicForm::where('name', 'Daily site report')->firstOrFail();
        $this->assertFalse($report->isData());
        $this->assertNull($report->data_source);

        $company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $site = Site::create(['company_id' => $company->id, 'name' => 'Yard 9', 'status' => 'active']);

        $this->get(route('admin.reports.index'))->assertSee('Report form')->assertSee('Daily site report');
        $this->get(route('admin.reports.show', $report))->assertOk()->assertSee('Yard 9')->assertSee('Submit');

        $this->post(route('admin.reports.submit', $report), ['data' => []])->assertSessionHasErrors('data.site');
        $this->post(route('admin.reports.submit', $report), ['data' => ['site' => (string) $site->id, 'notes' => 'All good']])->assertRedirect(route('admin.reports.show', $report));
        $this->assertSame(1, $report->submissions()->count());

        $sub = $report->submissions()->first();
        $this->get(route('admin.reports.submissions', $report))->assertOk()->assertSee('Yard 9');
        $this->get(route('admin.reports.submissions.show', [$report, $sub]))->assertOk()->assertSee('All good');
        $this->assertStringContainsString('Yard 9', $this->get(route('admin.reports.submissions.export', $report))->streamedContent());

        // A data report cannot be filled in.
        $data = DynamicForm::create(['type' => 'report', 'name' => 'D', 'data_source' => 'users', 'columns' => ['name'], 'status' => 'active']);
        $this->post(route('admin.reports.submit', $data), ['data' => []])->assertNotFound();

        // Permissions: view lets people fill it, only "see submissions" opens the answers.
        $staff = User::factory()->permitted(['reports.view', 'reports.fill'])->create();
        $this->actingAs($staff)->get(route('admin.reports.show', $report))->assertOk();
        $this->post(route('admin.reports.submit', $report), ['data' => ['site' => (string) $site->id]])->assertRedirect();
        $this->get(route('admin.reports.submissions', $report))->assertForbidden();
    }

    public function test_mobile_api_submits_a_report_form_and_keeps_data_reports_separate(): void
    {
        $this->seed();
        $fill = DynamicForm::create(['type' => 'report', 'name' => 'Daily report', 'status' => 'active']);
        $fill->fields()->create(['key' => 'worker', 'label' => 'Worker', 'type' => 'select', 'required' => true, 'options_source' => 'module', 'source_module' => 'users', 'sort_order' => 0]);
        $data = DynamicForm::create(['type' => 'report', 'name' => 'Users list', 'data_source' => 'users', 'columns' => ['name'], 'status' => 'active']);
        $token = $this->postJson('/api/login', ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])->json('data.token');
        $h = ['Authorization' => 'Bearer '.$token];
        $admin = User::where('email', 'admin@buraq.test')->first();
        $worker = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        $kinds = collect($this->getJson('/api/reports', $h)->assertOk()->json('data.reports'))->pluck('kind', 'name');
        $this->assertSame('fill', $kinds['Daily report']);
        $this->assertSame('data', $kinds['Users list']);

        $res = $this->getJson("/api/reports/{$fill->id}", $h)->assertOk()->assertJsonPath('data.report.kind', 'fill');
        $this->assertSame('Worker', $res->json('data.report.fields.0.label'));
        $this->assertNotEmpty($res->json('data.report.fields.0.options'));

        $this->postJson("/api/reports/{$fill->id}/submissions", ['data' => []], $h)->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->postJson("/api/reports/{$fill->id}/submissions", ['data' => ['worker' => (string) $admin->id]], $h)->assertStatus(422);
        $this->postJson("/api/reports/{$fill->id}/submissions", ['data' => ['worker' => (string) $worker->id]], $h)->assertCreated()->assertJsonPath('status', 'Success');
        $this->assertSame(1, $fill->submissions()->count());

        $this->postJson("/api/reports/{$data->id}/submissions", ['data' => []], $h)->assertStatus(422)->assertJsonPath('code', 'not_fillable');
        $this->getJson("/api/reports/{$fill->id}/run", $h)->assertStatus(422)->assertJsonPath('code', 'not_runnable');
        $this->getJson("/api/reports/{$data->id}/run", $h)->assertOk();
    }
}
