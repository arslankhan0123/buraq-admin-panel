<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DynamicForm;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function staff(array $permissions, array $scope = []): User
    {
        return User::factory()->permitted($permissions)->create(['data_scope' => $scope ?: null]);
    }

    public function test_default_is_everything_and_own_only_limits_companies_and_sites(): void
    {
        $this->seed();
        $mine = $this->staff(['companies.create', 'companies.edit', 'sites.create', 'sites.edit', 'companies.delete'], ['companies' => 'own', 'sites' => 'own']);
        $all = $this->staff(['companies.view', 'sites.view']);

        $this->actingAs($mine)->post(route('admin.companies.store'), ['name' => 'My Co', 'status' => 'active'])->assertRedirect();
        $myCompany = Company::where('name', 'My Co')->firstOrFail();
        $this->assertSame($mine->id, $myCompany->created_by);
        $other = Company::create(['name' => 'Their Co', 'status' => 'active']);

        $this->get(route('admin.companies.index'))->assertOk()->assertSee('My Co')->assertDontSee('Their Co');
        $this->get(route('admin.companies.edit', $other))->assertNotFound();
        $this->put(route('admin.companies.update', $other), ['name' => 'x', 'status' => 'active'])->assertNotFound();
        $this->delete(route('admin.companies.destroy', $other))->assertNotFound();
        $this->get(route('admin.companies.edit', $myCompany))->assertOk();

        // a site can only be put under a company the user may see
        $this->post(route('admin.sites.store'), ['company_id' => $other->id, 'name' => 'Sneaky', 'status' => 'active'])->assertSessionHasErrors('company_id');
        $this->post(route('admin.sites.store'), ['company_id' => $myCompany->id, 'name' => 'Gate A', 'status' => 'active'])->assertRedirect();
        $theirSite = Site::create(['company_id' => $other->id, 'name' => 'Their Gate', 'status' => 'active']);
        $this->get(route('admin.sites.index'))->assertSee('Gate A')->assertDontSee('Their Gate');
        $this->get(route('admin.sites.edit', $theirSite))->assertNotFound();

        // everybody else keeps seeing everything by default
        $this->actingAs($all)->get(route('admin.companies.index'))->assertSee('My Co')->assertSee('Their Co');
        $this->get(route('admin.sites.index'))->assertSee('Gate A')->assertSee('Their Gate');
    }

    public function test_users_scope_shows_only_myself_and_the_users_i_added(): void
    {
        $this->seed();
        Role::create(['slug' => 'staff', 'name' => 'Staff']);
        $me = $this->staff(['users.create', 'users.edit'], ['users' => 'own']);
        $stranger = User::factory()->create(['name' => 'Stranger Sam']);

        $this->actingAs($me)->post(route('admin.users.store'), ['name' => 'Added Ali', 'email' => 'ali@x.test', 'role' => 'staff', 'status' => 'active', 'password' => 'secret-pass-1', 'send_email' => 0])->assertRedirect();
        $ali = User::where('email', 'ali@x.test')->firstOrFail();
        $this->assertSame($me->id, $ali->created_by);

        $this->get(route('admin.users.index'))->assertSee('Added Ali')->assertDontSee('Stranger Sam');
        $this->get(route('admin.users.edit', $ali))->assertOk();
        $this->get(route('admin.users.edit', $stranger))->assertNotFound();
    }

    public function test_live_locations_own_scope_hides_other_people(): void
    {
        $this->seed();
        $me = $this->staff(['locations.view'], ['locations' => 'own']);
        $other = User::factory()->create(['name' => 'Walker Wali', 'status' => 'active']);

        $names = collect($this->actingAs($me)->getJson(route('admin.locations.data'))->assertOk()->json('users'))->pluck('name');
        $this->assertTrue($names->contains($me->name));
        $this->assertFalse($names->contains('Walker Wali'));
        $this->getJson(route('admin.locations.trail', $other->id))->assertNotFound();
        $this->getJson(route('admin.locations.trail', $me->id))->assertOk();

        $all = $this->staff(['locations.view']);
        $this->actingAs($all)->getJson(route('admin.locations.trail', $other->id))->assertOk();
    }

    public function test_answers_scope_shows_only_my_own_submissions(): void
    {
        $this->seed();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Visit', 'status' => 'active']);
        $form->fields()->create(['key' => 'note', 'label' => 'Note', 'type' => 'text', 'sort_order' => 0]);
        $me = $this->staff(['forms.submissions', 'forms.delete'], ['forms' => 'own']);
        $other = User::factory()->create();
        $mine = $form->submissions()->create(['user_id' => $me->id, 'data' => ['note' => 'my own note']]);
        $theirs = $form->submissions()->create(['user_id' => $other->id, 'data' => ['note' => 'their secret note']]);

        $this->actingAs($me)->get(route('admin.forms.submissions', $form))->assertOk()->assertSee('my own note')->assertDontSee('their secret note');
        $this->get(route('admin.forms.submissions.show', [$form, $mine]))->assertOk();
        $this->get(route('admin.forms.submissions.show', [$form, $theirs]))->assertNotFound();
        $this->delete(route('admin.forms.submissions.destroy', [$form, $theirs]))->assertNotFound();
        $csv = $this->get(route('admin.forms.submissions.export', $form))->assertOk()->streamedContent();
        $this->assertStringContainsString('my own note', $csv);
        $this->assertStringNotContainsString('their secret note', $csv);
        $this->assertDatabaseHas('dynamic_submissions', ['id' => $theirs->id]);

        $all = $this->staff(['forms.submissions']);
        $this->actingAs($all)->get(route('admin.forms.submissions', $form))->assertSee('my own note')->assertSee('their secret note');
    }

    public function test_scope_is_set_on_the_user_form_and_cannot_be_widened_by_someone_limited(): void
    {
        $this->seed();
        Role::create(['slug' => 'staff', 'name' => 'Staff']);
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Limited Lina', 'email' => 'lina@x.test', 'role' => 'staff', 'status' => 'active', 'password' => 'secret-pass-1', 'send_email' => 0,
            'permissions' => ['companies.view', 'users.create'], 'data_scope' => ['companies' => 'own', 'sites' => 'all', 'bogus' => 'own'],
        ])->assertRedirect();
        $lina = User::where('email', 'lina@x.test')->firstOrFail();
        $this->assertSame('own', $lina->dataScope('companies'));
        $this->assertSame('all', $lina->dataScope('sites'));
        $this->assertSame('all', $lina->dataScope('forms'));

        // the edit form shows the saved choice
        $this->get(route('admin.users.edit', $lina))->assertOk()->assertSee('Only companies I added');

        // Lina is limited on companies: whoever she creates can never be given "all companies"
        $this->actingAs($lina)->post(route('admin.users.store'), [
            'name' => 'Junior Jo', 'email' => 'jo@x.test', 'role' => 'staff', 'status' => 'active', 'password' => 'secret-pass-1', 'send_email' => 0,
            'permissions' => ['companies.view'], 'data_scope' => ['companies' => 'all'],
        ])->assertRedirect();
        $this->assertSame('own', User::where('email', 'jo@x.test')->firstOrFail()->dataScope('companies'));

        // master admins are never limited
        $this->assertSame('all', $admin->dataScope('companies'));
    }
}
