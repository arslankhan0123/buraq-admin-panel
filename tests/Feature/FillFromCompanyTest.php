<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DynamicForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FillFromCompanyTest extends TestCase
{
    use RefreshDatabase;

    protected function form(string $locationType): DynamicForm
    {
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Shift', 'status' => 'active']);
        $form->fields()->create(['key' => 'security_company', 'label' => 'Security Company', 'type' => 'select', 'required' => true, 'options_source' => 'module', 'source_module' => 'companies', 'only_active' => true, 'sort_order' => 0]);
        $form->fields()->create(['key' => 'location', 'label' => 'Location', 'type' => $locationType, 'required' => true, 'options_source' => 'module', 'source_module' => 'sites', 'only_active' => true, 'sort_order' => 1]);

        return $form;
    }

    public function test_location_follows_the_company_picked_on_the_fill_page(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $company = Company::create(['name' => 'Elite', 'status' => 'active', 'address' => '3961 52 Ave NE', 'city' => 'Calgary', 'country' => 'Canada']);

        // works for a Location input of any type, even a dropdown with no options
        foreach (['text', 'select'] as $type) {
            $form = $this->form($type);
            $this->actingAs($admin)->get(route('admin.forms.show', $form))
                ->assertOk()
                ->assertSee('data-fill-from="in_security_company"', false)
                ->assertSee('3961 52 Ave NE, Calgary, Canada', false)
                ->assertDontSee('No options available yet');

            // typed text is kept
            $this->post(route('admin.forms.submit', $form), ['data' => ['security_company' => $company->id, 'location' => 'Gate 2']])->assertSessionHasNoErrors();
            $this->assertSame('Gate 2', $form->submissions()->latest('id')->first()->data['location']);

            // left empty (e.g. by the mobile app) the server fills it from the company
            $this->post(route('admin.forms.submit', $form), ['data' => ['security_company' => $company->id, 'location' => '']])->assertSessionHasNoErrors();
            $s = $form->submissions()->latest('id')->first();
            $this->assertSame('3961 52 Ave NE, Calgary, Canada', $s->data['location']);
            $this->get(route('admin.forms.submissions.show', [$form, $s]))->assertOk()->assertSee('3961 52 Ave NE, Calgary, Canada');

            $form->delete();
        }
    }

    public function test_forms_without_a_company_dropdown_are_untouched(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Plain', 'status' => 'active']);
        $form->fields()->create(['key' => 'location', 'label' => 'Location', 'type' => 'text', 'sort_order' => 0]);

        $this->actingAs($admin)->get(route('admin.forms.show', $form))->assertOk()->assertDontSee('data-fill-from', false);
    }
}
