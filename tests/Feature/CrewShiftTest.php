<?php

namespace Tests\Feature;

use App\Models\Crew;
use App\Models\CrewSchedule;
use App\Models\Runsheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrewShiftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUpCrew(): array
    {
        $this->seed();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $crew = Crew::create(['title' => 'Night Patrol', 'created_by' => $admin->id]);
        $rs = Runsheet::create(['name' => 'Route A', 'created_by' => $admin->id, 'day_times' => []]);

        return [$admin, $crew, $rs];
    }

    public function test_shifts_button_and_save_and_load(): void
    {
        [$admin, $crew, $rs] = $this->setUpCrew();
        $this->actingAs($admin)->get(route('admin.crews.index'))->assertOk()->assertSee('data-shifts', false)->assertSee('Route A');

        $this->put(route('admin.crews.shifts.update', $crew), [
            'week_start_date' => '2026-12-21', 'notes' => 'Bring radios',
            'shifts' => [
                ['id' => '', 'type' => 'runsheet', 'date' => '2026-12-21', 'runsheet_id' => $rs->id, 'shift_name' => '', 'start_time' => '08:00', 'end_time' => '16:00'],
                ['id' => '', 'type' => 'runsheet', 'date' => '2026-12-23', 'runsheet_id' => $rs->id, 'shift_name' => 'Late', 'start_time' => '20:00', 'end_time' => '04:00'],
            ],
        ])->assertRedirect(route('admin.crews.index'));

        $schedule = CrewSchedule::firstOrFail();
        $this->assertSame(2, $schedule->shifts()->count());
        $this->assertSame('Regular Shift', $schedule->shifts()->first()->shift_name);

$json = $this->getJson(route('admin.crews.shifts', [$crew, 'week' => '2026-12-24']))->assertOk()->json();
        $this->assertSame('2026-12-21', $json['week_start_date']);
        $this->assertSame('Bring radios', $json['notes']);
        $this->assertCount(2, $json['shifts']);

        // Resave with one shift: the other is removed, the kept one is updated.
        $keep = $json['shifts'][0];
        $this->put(route('admin.crews.shifts.update', $crew), [
            'week_start_date' => '2026-12-21',
            'shifts' => [['id' => $keep['id'], 'type' => 'runsheet', 'date' => '2026-12-21', 'runsheet_id' => $rs->id, 'shift_name' => 'Day', 'start_time' => '09:00', 'end_time' => '17:00']],
        ])->assertRedirect();
        $this->assertSame(1, $schedule->shifts()->count());
        $this->assertSame('Day', $schedule->shifts()->first()->shift_name);
    }

    public function test_validation_and_permission(): void
    {
        [$admin, $crew, $rs] = $this->setUpCrew();
        $bad = ['week_start_date' => '2026-12-21', 'shifts' => [['type' => 'runsheet', 'date' => '2026-12-21', 'runsheet_id' => 9999, 'start_time' => '08:00', 'end_time' => '16:00']]];
        $this->actingAs($admin)->put(route('admin.crews.shifts.update', $crew), $bad)->assertSessionHasErrors('shifts.0.runsheet_id');

        $outside = ['week_start_date' => '2026-12-21', 'shifts' => [['type' => 'runsheet', 'date' => '2027-01-05', 'runsheet_id' => $rs->id, 'start_time' => '08:00', 'end_time' => '16:00']]];
        $this->put(route('admin.crews.shifts.update', $crew), $outside)->assertSessionHasErrors('shifts');

        $viewer = User::factory()->permitted(['crews.view'])->create();
        $this->actingAs($viewer)->get(route('admin.crews.index'))->assertOk()->assertDontSee('data-shifts', false);
        $this->get(route('admin.crews.shifts', $crew))->assertForbidden();
    }

    public function test_shift_permissions_are_separate_add_edit_delete(): void
    {
        [$admin, $crew, $rs] = $this->setUpCrew();
        $row = fn (array $x = []) => array_merge(['id' => '', 'type' => 'runsheet', 'date' => '2026-12-21', 'runsheet_id' => $rs->id, 'shift_name' => 'A', 'start_time' => '08:00', 'end_time' => '16:00'], $x);
        $save = fn (array $shifts, $notes = null) => ['week_start_date' => '2026-12-21', 'notes' => $notes, 'shifts' => $shifts];

        $viewer = User::factory()->permitted(['crews.view', 'shifts.view'])->create();
        $this->actingAs($viewer)->get(route('admin.crews.index'))->assertSee('data-shifts', false);
        $this->getJson(route('admin.crews.shifts', $crew))->assertOk();
        $this->put(route('admin.crews.shifts.update', $crew), $save([$row()]))->assertForbidden();

        $adder = User::factory()->permitted(['shifts.view', 'shifts.create'])->create();
        $this->actingAs($adder)->put(route('admin.crews.shifts.update', $crew), $save([$row()]))->assertRedirect();
        $id = CrewSchedule::firstOrFail()->shifts()->firstOrFail()->id;
        $this->put(route('admin.crews.shifts.update', $crew), $save([$row(['id' => $id, 'shift_name' => 'B'])]))->assertForbidden();
        $this->put(route('admin.crews.shifts.update', $crew), $save([]))->assertForbidden();

        $editor = User::factory()->permitted(['shifts.view', 'shifts.edit'])->create();
        $this->actingAs($editor)->put(route('admin.crews.shifts.update', $crew), $save([$row(['id' => $id, 'shift_name' => 'B'])]))->assertRedirect();
        $this->put(route('admin.crews.shifts.update', $crew), $save([]))->assertForbidden();

        $deleter = User::factory()->permitted(['shifts.view', 'shifts.delete'])->create();
        $this->actingAs($deleter)->put(route('admin.crews.shifts.update', $crew), $save([]))->assertRedirect();
        $this->assertSame(0, CrewSchedule::firstOrFail()->shifts()->count());
    }

    public function test_own_data_scope_only_shows_and_touches_own_shifts(): void
    {
        $this->travelTo('2026-12-22 10:00'); // the shifts below are in this week
        [$admin, $crew, $rs] = $this->setUpCrew();
        $row = fn (array $x = []) => array_merge(['id' => '', 'type' => 'runsheet', 'date' => '2026-12-21', 'runsheet_id' => $rs->id, 'shift_name' => 'A', 'start_time' => '08:00', 'end_time' => '16:00'], $x);
        $save = fn (array $shifts) => ['week_start_date' => '2026-12-21', 'shifts' => $shifts];

        $this->actingAs($admin)->put(route('admin.crews.shifts.update', $crew), $save([$row(['shift_name' => 'Admin shift'])]))->assertRedirect();
        $this->assertNotNull(CrewSchedule::firstOrFail()->shifts()->first()->created_by);

        $mine = User::factory()->permitted(['shifts.view', 'shifts.create', 'shifts.delete'])->create(['data_scope' => ['shifts' => 'own']]);
        $this->actingAs($mine)->getJson(route('admin.crews.shifts', $crew))->assertOk()->assertJsonCount(0, 'shifts');
        $this->put(route('admin.crews.shifts.update', $crew), $save([$row(['shift_name' => 'Mine'])]))->assertRedirect();
        $this->assertSame(2, CrewSchedule::firstOrFail()->shifts()->count());
        $this->getJson(route('admin.crews.shifts', $crew))->assertJsonCount(1, 'shifts')->assertJsonPath('shifts.0.shift_name', 'Mine');

        // Removing everything they can see leaves the admin's shift alone.
        $this->put(route('admin.crews.shifts.update', $crew), $save([]))->assertRedirect();
        $this->assertSame(['Admin shift'], CrewSchedule::firstOrFail()->shifts()->pluck('shift_name')->all());
    }

    public function test_week_limits_per_user(): void
    {
        [$admin, $crew, $rs] = $this->setUpCrew();
        $monday = now()->startOfWeek();
        $u = User::factory()->permitted(['shifts.view', 'shifts.create'])->create(['shift_weeks' => ['prev' => 1, 'next' => 0]]);
        $this->actingAs($u);

        foreach ([0, -1] as $w) {
            $this->getJson(route('admin.crews.shifts', [$crew, 'week' => $monday->copy()->addWeeks($w)->toDateString()]))->assertOk();
        }
        $this->getJson(route('admin.crews.shifts', [$crew, 'week' => $monday->copy()->subWeeks(2)->toDateString()]))->assertForbidden();
        $this->getJson(route('admin.crews.shifts', [$crew, 'week' => $monday->copy()->addWeek()->toDateString()]))->assertForbidden();

        $future = $monday->copy()->addWeek();
        $body = ['week_start_date' => $future->toDateString(), 'shifts' => [['type' => 'runsheet', 'date' => $future->toDateString(), 'runsheet_id' => $rs->id, 'start_time' => '08:00', 'end_time' => '16:00']]];
        $this->put(route('admin.crews.shifts.update', $crew), $body)->assertForbidden();

        // No limit set (existing users) and master admins can go anywhere.
        $free = User::factory()->permitted(['shifts.view'])->create();
        $this->actingAs($free)->getJson(route('admin.crews.shifts', [$crew, 'week' => $monday->copy()->addWeeks(30)->toDateString()]))->assertOk();
        $this->assertSame(['prev' => null, 'next' => null], $admin->shiftWeeks());
    }

    public function test_week_limits_are_set_on_the_user_form_and_cannot_be_widened(): void
    {
        $this->seed();
        \App\Models\Role::create(['slug' => 'staff', 'name' => 'Staff']);
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $base = ['role' => 'staff', 'status' => 'active', 'password' => 'secret-pass-1', 'send_email' => 0];

        $this->actingAs($admin)->post(route('admin.users.store'), $base + ['name' => 'Lead', 'email' => 'lead@x.test', 'permissions' => ['users.create', 'shifts.view'], 'shift_weeks' => ['prev' => '2', 'next' => '']])->assertRedirect();
        $lead = User::where('email', 'lead@x.test')->firstOrFail();
        $this->assertSame(['prev' => 2, 'next' => null], $lead->shiftWeeks());
        $this->get(route('admin.users.edit', $lead))->assertOk()->assertSee('Previous weeks')->assertSee('Next weeks');

        // Lead may only go back 2 weeks, so whoever they add gets at most that.
        $this->actingAs($lead)->post(route('admin.users.store'), $base + ['name' => 'Jr', 'email' => 'jr@x.test', 'permissions' => ['shifts.view'], 'shift_weeks' => ['prev' => '52', 'next' => '']])->assertRedirect();
        $this->assertSame(['prev' => 2, 'next' => null], User::where('email', 'jr@x.test')->firstOrFail()->shiftWeeks());
    }
}
