<?php

namespace Tests\Feature;

use App\Models\DynamicForm;
use App\Models\Setting;
use App\Models\User;
use App\Support\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Pdf::available()) {
            $this->markTestSkipped('dompdf is not installed (composer require dompdf/dompdf).');
        }
    }

    protected function admin(): User
    {
        $this->seed();

        return User::where('email', 'admin@buraq.test')->firstOrFail();
    }

    protected function form(): DynamicForm
    {
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Shift report', 'description' => 'Daily patrol', 'status' => 'active']);
        $form->fields()->create(['key' => 'guard', 'label' => 'Guard', 'type' => 'text', 'sort_order' => 0]);
        $form->fields()->create(['key' => 'patrol', 'label' => 'Patrol entries', 'type' => 'group', 'multiple' => true, 'sort_order' => 1, 'columns' => [
            ['key' => 'time', 'label' => 'Time', 'type' => 'text', 'required' => false, 'options' => null],
            ['key' => 'summary', 'label' => 'Summary', 'type' => 'text', 'required' => false, 'options' => null],
        ]]);

        return $form;
    }

    protected function assertPdf($response): string
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);

        return $body;
    }

    public function test_answers_and_a_single_answer_download_as_pdf(): void
    {
        $admin = $this->admin();
        $form = $this->form();
        $s = $form->submissions()->create(['user_id' => $admin->id, 'data' => ['guard' => 'Ijaz', 'patrol' => [['time' => '19:00', 'summary' => 'done']]]]);

        $this->actingAs($admin)->get(route('admin.forms.submissions', $form))->assertSee('Download PDF');
        $this->assertPdf($this->get(route('admin.forms.submissions.pdf', $form)));
        $this->assertPdf($this->get(route('admin.forms.submissions.pdf.one', [$form, $s])));
        $this->get(route('admin.forms.submissions.show', [$form, $s]))->assertSee('Download PDF');
    }

    public function test_pdf_follows_the_same_permissions_and_scope_as_the_answers(): void
    {
        $this->seed();
        $form = $this->form();
        $other = User::factory()->create();
        $theirs = $form->submissions()->create(['user_id' => $other->id, 'data' => ['guard' => 'x']]);

        $plain = User::factory()->permitted(['forms.view'])->create();
        $this->actingAs($plain)->get(route('admin.forms.submissions.pdf', $form))->assertForbidden();

        $limited = User::factory()->permitted(['forms.submissions'])->create(['data_scope' => ['forms' => 'own']]);
        $this->actingAs($limited)->get(route('admin.forms.submissions.pdf.one', [$form, $theirs]))->assertNotFound();
        $this->assertPdf($this->get(route('admin.forms.submissions.pdf', $form)));
    }

    public function test_data_report_downloads_as_pdf_and_company_details_reach_the_cover(): void
    {
        $admin = $this->admin();
        $report = DynamicForm::create(['type' => 'report', 'name' => 'People', 'data_source' => 'users', 'columns' => ['name', 'email'], 'status' => 'active']);
        Setting::put('company_name', 'Elite Guard Services');

        $this->actingAs($admin)->get(route('admin.reports.show', $report))->assertSee('Download PDF');
        $this->assertPdf($this->get(route('admin.reports.pdf', $report)));

        // the shared template carries the company details (default Buraq details until saved)
        $html = view('pdf.document', ['title' => 'T', 'subtitle' => null, 'meta' => ['A' => 'b'], 'metaTitle' => 'Info', 'company' => \App\Support\CompanyProfile::details(), 'logo' => \App\Support\CompanyProfile::logoDataUri(), 'content' => ''])->render();
        $this->assertStringContainsString('Elite Guard Services', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
    }

    public function test_defaults_show_until_company_details_are_saved(): void
    {
        $this->seed();
        $d = \App\Support\CompanyProfile::details();
        $this->assertSame('Buraq', $d['name']);
        $this->assertSame('info@buraq.com', $d['email']);
        $this->assertStringContainsString('brand/buraq-logo.png', \App\Support\CompanyProfile::logoUrl());
        $this->assertStringContainsString('brand/favicon.ico', \App\Support\CompanyProfile::faviconUrl());

        Setting::put('company_email', 'hello@elite.test');
        \App\Support\CompanyProfile::forget();
        $this->assertSame('hello@elite.test', \App\Support\CompanyProfile::details()['email']);
        $this->assertSame('Buraq', \App\Support\CompanyProfile::details()['name']);
    }
}
