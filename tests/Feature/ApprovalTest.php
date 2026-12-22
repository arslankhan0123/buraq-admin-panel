<?php

namespace Tests\Feature;

use App\Models\DynamicForm;
use App\Models\DynamicSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function master(): User
    {
        $this->seed();

        return User::where('email', 'admin@buraq.test')->firstOrFail();
    }

    protected function shiftForm(string $type = 'form'): DynamicForm
    {
        $form = DynamicForm::create(['type' => $type, 'name' => 'Shift Adjustment', 'status' => 'active', 'needs_approval' => true]);
        $form->fields()->create(['key' => 'reason', 'label' => 'Reason', 'type' => 'text', 'required' => true, 'sort_order' => 0]);
        $form->fields()->create(['key' => 'approved_hours', 'label' => 'Approved Hours', 'type' => 'number', 'required' => true, 'filled_by' => 'approver', 'sort_order' => 1]);
        $form->fields()->create(['key' => 'supervisor_signature', 'label' => 'Supervisor Signature', 'type' => 'file', 'filled_by' => 'approver', 'sort_order' => 2]);

        return $form->load('fields');
    }

    protected function pending(DynamicForm $form, User $by): DynamicSubmission
    {
        return $form->submissions()->create(['user_id' => $by->id, 'data' => ['reason' => 'Swap'], 'status' => 'pending']);
    }

    protected function api(User $user): static
    {
        return $this->withToken($this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('data.token'));
    }

    public function test_guard_sends_a_request_from_the_app_and_cannot_fill_the_approver_part(): void
    {
        $this->master();
        $form = $this->shiftForm();
        $guard = User::factory()->create(['status' => 'active']);
        $this->api($guard);

        $this->getJson("/api/forms/{$form->id}")->assertOk()->assertJsonPath('data.form.needs_approval', true)
            ->assertJsonCount(1, 'data.form.fields')->assertJsonPath('data.form.fields.0.key', 'reason');

        $this->postJson("/api/forms/{$form->id}/submissions", ['status' => 'approved', 'data' => ['reason' => 'Swap', 'approved_hours' => 12, 'status' => 'approved']])
            ->assertCreated()->assertJsonPath('data.submission.status', 'pending');

        $s = $form->submissions()->firstOrFail();
        $this->assertSame('pending', $s->status);
        $this->assertSame(['reason' => 'Swap'], $s->data);
    }

    public function test_approver_approves_with_note_hours_and_signature_and_the_guard_sees_it(): void
    {
        Storage::fake();
        $this->master();
        $form = $this->shiftForm();
        $guard = User::factory()->create(['status' => 'active']);
        $boss = User::factory()->permitted(['forms.submissions'])->create(['name' => 'Boss Bilal']);
        $s = $this->pending($form, $guard);
        $url = route('admin.forms.submissions.review', [$form, $s]);

        $this->actingAs($boss)->get(route('admin.forms.submissions.show', [$form, $s]))->assertOk()->assertSee('Approve or deny')->assertSee('Approved Hours');
        $this->post($url, ['decision' => 'approved'])->assertSessionHasErrors('data.approved_hours');
        $this->post($url, ['decision' => 'maybe'])->assertSessionHasErrors('decision');
        $this->assertTrue($s->fresh()->isPending());

        $this->post($url, ['decision' => 'approved', 'note' => 'Theek hai', 'data' => [
            'approved_hours' => 8, 'reason' => 'changed by approver', 'supervisor_signature' => UploadedFile::fake()->image('sign.png'),
        ]])->assertRedirect(route('admin.forms.submissions.show', [$form, $s]));

        $s->refresh();
        $this->assertSame(['approved', $boss->id, 'Theek hai'], [$s->status, $s->reviewed_by, $s->review_note]);
        $this->assertSame('Swap', $s->data['reason']); // the request itself stays as it was sent
        $this->assertSame(8, $s->data['approved_hours']);
        Storage::assertExists($s->data['supervisor_signature']['path']);

        $this->get(route('admin.forms.submissions.show', [$form, $s]))->assertSee('Boss Bilal')->assertSee('Theek hai')->assertDontSee('Approve or deny');
        $csv = $this->get(route('admin.forms.submissions.export', $form))->streamedContent();
        $this->assertStringContainsString('Boss Bilal', $csv);
        $this->assertStringContainsString('Approved', $csv);

        // A second decision is refused.
        $this->post($url, ['decision' => 'denied'])->assertSessionHas('error');
        $this->assertSame('approved', $s->fresh()->status);

        $this->api($guard)->getJson("/api/forms/{$form->id}/submissions")->assertOk()
            ->assertJsonPath('data.submissions.0.status', 'approved')->assertJsonPath('data.submissions.0.review_note', 'Theek hai')
            ->assertJsonPath('data.submissions.0.approver_answers.0.value', '8');
    }

    public function test_denying_does_not_need_the_approver_inputs(): void
    {
        $master = $this->master();
        $form = $this->shiftForm('report');
        $s = $this->pending($form, User::factory()->create());

        $this->actingAs($master)->post(route('admin.reports.submissions.review', [$form, $s]), ['decision' => 'denied', 'note' => 'No cover'])->assertSessionHasNoErrors();
        $this->assertSame('denied', $s->fresh()->status);
    }

    public function test_everybody_who_sees_the_answers_can_decide_also_on_their_own_request(): void
    {
        $this->master();
        $form = $this->shiftForm();
        $guard = User::factory()->permitted(['forms.view', 'forms.fill'])->create();
        $admin = User::factory()->permitted(['forms.submissions'])->create();
        $own = $this->pending($form, $admin);
        $url = route('admin.forms.submissions.review', [$form, $own]);
        $body = ['decision' => 'approved', 'data' => ['approved_hours' => 8]];

        // Can fill in the form but not see the answers.
        $this->actingAs($guard)->post($url, $body)->assertForbidden();
        $this->assertTrue($own->fresh()->isPending());

        $this->actingAs($admin)->get(route('admin.forms.submissions.show', [$form, $own]))->assertOk()->assertSee('Approve or deny');
        $this->post($url, $body)->assertSessionHasNoErrors();
        $this->assertSame('approved', $own->fresh()->status);
    }

    public function test_people_only_see_their_own_requests(): void
    {
        $this->master();
        $form = $this->shiftForm();
        $a = User::factory()->create(['status' => 'active']);
        $this->pending($form, User::factory()->create());
        $mine = $this->pending($form, $a);

        $this->api($a)->getJson("/api/forms/{$form->id}/submissions?status=pending")->assertOk()
            ->assertJsonPath('data.count', 1)->assertJsonPath('data.submissions.0.id', $mine->id)->assertJsonPath('data.submissions.0.approver_answers', []);
    }

    public function test_builder_saves_approval_and_queues_answers_that_were_already_there(): void
    {
        $master = $this->master();
        $form = DynamicForm::create(['type' => 'form', 'name' => 'Shift', 'status' => 'active']);
        $f1 = $form->fields()->create(['key' => 'reason', 'label' => 'Reason', 'type' => 'text']);
        $f2 = $form->fields()->create(['key' => 'hours', 'label' => 'Hours', 'type' => 'number', 'sort_order' => 1]);
        $old = $form->submissions()->create(['user_id' => $master->id, 'data' => ['reason' => 'x', 'hours' => 1]]);
        $fields = fn ($by1, $by2) => [
            ['id' => $f1->id, 'label' => 'Reason', 'type' => 'text', 'filled_by' => $by1],
            ['id' => $f2->id, 'label' => 'Hours', 'type' => 'number', 'filled_by' => $by2],
        ];
        $url = route('admin.forms.update', $form);

        $this->actingAs($master)->put($url, ['name' => 'Shift', 'status' => 'active', 'needs_approval' => 1, 'fields' => $fields('approver', 'approver')])->assertSessionHasErrors('fields');
        $this->put($url, ['name' => 'Shift', 'status' => 'active', 'needs_approval' => 1, 'fields' => $fields('user', 'approver')])->assertSessionHasNoErrors();

        $form = $form->fresh('fields');
        $this->assertTrue($form->needs_approval);
        $this->assertSame(['user', 'approver'], $form->fields->pluck('filled_by')->all());
        $this->assertSame('pending', $old->fresh()->status);

        $this->get(route('admin.forms.edit', $form))->assertOk()->assertSee('"filled_by":"approver"', false);
        $this->get(route('admin.forms.index'))->assertSee('1 pending');
        $this->get(route('admin.forms.submissions', [$form, 'status' => 'pending']))->assertOk()->assertSee('Pending (1)');
        $this->get(route('admin.forms.submissions', [$form, 'status' => 'denied']))->assertOk()->assertSee('Nothing denied');
        $this->get(route('admin.forms.show', $form))->assertDontSee('data[hours]', false)->assertSee('Your latest requests');

        // Switched off again: every input belongs to the person submitting.
        $this->put($url, ['name' => 'Shift', 'status' => 'active', 'needs_approval' => 0, 'fields' => $fields('user', 'approver')]);
        $this->assertSame(['user', 'user'], $form->fresh('fields')->fields->pluck('filled_by')->all());
    }
}
