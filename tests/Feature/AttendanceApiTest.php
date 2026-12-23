<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Crew;
use App\Models\CrewSchedule;
use App\Models\CrewShift;
use App\Models\Company;
use App\Models\Runsheet;
use App\Models\RunsheetEntry;
use App\Models\Site;
use App\Models\ShiftAttendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $worker;
    protected Crew $crew;
    protected Runsheet $runsheet;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Asia/Karachi']);
        Storage::fake();
        $this->seed();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $this->worker = User::factory()->create();
        $this->crew = Crew::create(['title' => 'Night Patrol', 'created_by' => $admin->id]);
        $this->crew->users()->attach($this->worker->id);
        $this->runsheet = Runsheet::create(['name' => 'Route A', 'created_by' => $admin->id, 'day_times' => []]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function shift(string $date, string $start, string $end, string $name = 'S'): CrewShift
    {
        $schedule = CrewSchedule::firstOrCreate(['crew_id' => $this->crew->id, 'week_start_date' => Carbon::parse($date)->startOfWeek()->toDateString()]);

        return $schedule->shifts()->create(['type' => 'runsheet', 'runsheet_id' => $this->runsheet->id, 'date' => $date, 'shift_name' => $name, 'start_time' => $start, 'end_time' => $end]);
    }

    protected function at(string $t): void
    {
        Carbon::setTestNow(Carbon::parse($t, 'Asia/Karachi'));
    }

    protected function h(?User $u = null): array
    {
        [, $plain] = ApiToken::issue($u ?? $this->worker, 't');

        return ['Authorization' => 'Bearer '.$plain];
    }

    protected function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('photo.jpg');
    }

    protected function body(CrewShift $s): array
    {
        return ['shift_id' => $s->id, 'latitude' => 24.8607, 'longitude' => 67.0011] + ['image' => $this->photo()];
    }

    public function test_clock_in_is_allowed_from_15_minutes_before_the_start(): void
    {
        $s = $this->shift('2026-12-24', '16:00', '23:00');

        $this->at('2026-12-24 15:44');
        $this->post('/api/attendance/clock-in', $this->body($s), $this->h() + ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'clock_in_too_early');
        $this->assertSame(0, ShiftAttendance::count());

        $this->at('2026-12-24 15:45');
        $r = $this->post('/api/attendance/clock-in', $this->body($s), $this->h() + ['Accept' => 'application/json'])->assertOk();
        $r->assertJsonPath('data.attendance.status', 'active')->assertJsonPath('data.attendance.has_clock_in_image', true)
            ->assertJsonPath('data.shift.attendance.status', 'clocked_in')->assertJsonPath('data.shift.attendance.next_action', 'clock_out');
        $a = ShiftAttendance::firstOrFail();
        $this->assertSame($this->worker->id, $a->user_id);
        Storage::assertExists($a->clock_in_image);
    }

    public function test_too_early_message_says_when_it_opens(): void
    {
        $s = $this->shift('2026-12-24', '16:00', '23:00');
        $this->at('2026-12-24 12:00');
        $msg = $this->postJson('/api/attendance/clock-in', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertStatus(422)->json('message');
        $this->assertStringContainsString('15 minutes before', $msg);
        $this->assertStringContainsString('04:00 PM', $msg);
        $this->assertStringContainsString('3h 45m', $msg);
    }

    public function test_cannot_clock_in_after_the_shift_ended_or_twice(): void
    {
        $s = $this->shift('2026-12-24', '08:00', '16:00');
        $this->at('2026-12-24 16:00');
        $this->postJson('/api/attendance/clock-in', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertStatus(422)->assertJsonPath('code', 'shift_ended');

        $this->at('2026-12-24 09:00');
        $this->postJson('/api/attendance/clock-in', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertOk();
        $this->postJson('/api/attendance/clock-in', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertStatus(422)->assertJsonPath('code', 'already_clocked_in');
    }

    public function test_clock_out_needs_a_clock_in_and_completes_the_shift(): void
    {
        $s = $this->shift('2026-12-24', '08:00', '16:00');
        $this->at('2026-12-24 08:05');
        $this->postJson('/api/attendance/clock-out', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertStatus(422)->assertJsonPath('code', 'not_clocked_in');

        $this->postJson('/api/attendance/clock-in', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertOk();
        $this->at('2026-12-24 16:10'); // even after the end, a clocked-in user can still clock out
        $r = $this->post('/api/attendance/clock-out', $this->body($s), $this->h() + ['Accept' => 'application/json'])->assertOk();
        $r->assertJsonPath('data.attendance.status', 'completed')->assertJsonPath('data.attendance.worked_minutes', 485)
            ->assertJsonPath('data.shift.attendance.status', 'completed')->assertJsonPath('data.shift.attendance.next_action', 'completed')
            ->assertJsonPath('data.shift.attendance.message', 'Completed');
        $this->postJson('/api/attendance/clock-out', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertStatus(422)->assertJsonPath('code', 'already_completed');
    }

    public function test_night_shift_can_be_clocked_out_after_midnight(): void
    {
        $s = $this->shift('2026-12-24', '20:00', '06:00');
        $this->at('2026-12-24 19:50');
        $this->postJson('/api/attendance/clock-in', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertOk();
        $this->at('2026-12-25 06:00');
        $this->postJson('/api/attendance/clock-out', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertOk()
            ->assertJsonPath('data.attendance.worked_minutes', 610);
    }

    public function test_a_photo_is_required_to_clock_in_and_out(): void
    {
        $s = $this->shift('2026-12-24', '08:00', '16:00');
        $this->at('2026-12-24 08:00');
        $noPhoto = ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 2];

        $r = $this->postJson('/api/attendance/clock-in', $noPhoto, $this->h())->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->assertStringContainsString('Take a photo to clock in.', $r->getContent());
        $this->assertSame(0, ShiftAttendance::count());

        $this->postJson('/api/attendance/clock-in', $this->body($s), $this->h())->assertOk()->assertJsonPath('data.attendance.has_clock_in_image', true);
        $r = $this->postJson('/api/attendance/clock-out', $noPhoto, $this->h())->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->assertStringContainsString('Take a photo to clock out.', $r->getContent());
        $this->assertNull(ShiftAttendance::first()->clock_out_at);

        $this->postJson('/api/attendance/clock-out', $this->body($s), $this->h())->assertOk()->assertJsonPath('data.attendance.has_clock_out_image', true);
    }

    public function test_only_own_crew_shifts_and_valid_input(): void
    {
        $other = Crew::create(['title' => 'Other', 'created_by' => $this->crew->created_by]);
        $sched = CrewSchedule::create(['crew_id' => $other->id, 'week_start_date' => '2026-12-21']);
        $theirs = $sched->shifts()->create(['type' => 'runsheet', 'runsheet_id' => $this->runsheet->id, 'date' => '2026-12-24', 'shift_name' => 'X', 'start_time' => '08:00', 'end_time' => '16:00']);
        $this->at('2026-12-24 09:00');

        $this->postJson('/api/attendance/clock-in', ['shift_id' => $theirs->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertForbidden()->assertJsonPath('code', 'not_your_shift');
        $this->postJson('/api/attendance/clock-in', ['shift_id' => 999, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertForbidden();
        $this->postJson('/api/attendance/clock-in', ['shift_id' => $theirs->id], $this->h())->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->postJson('/api/attendance/clock-in', ['shift_id' => $theirs->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()])->assertUnauthorized();
    }

    public function test_shift_lists_tell_the_app_which_button_to_show(): void
    {
        $day = $this->shift('2026-12-24', '08:00', '16:00', 'Day');
        $late = $this->shift('2026-12-24', '20:00', '23:00', 'Late');
        $past = $this->shift('2026-12-23', '08:00', '16:00', 'Past');
        $this->at('2026-12-24 07:50');

        $find = fn (array $shifts, string $name) => collect($shifts)->firstWhere('name', $name)['attendance'];
        $week = fn () => $this->getJson('/api/shifts', $this->h())->assertOk()->json('data.shifts');

        $a = $find($week(), 'Day');
        $this->assertSame(['not_clocked_in', 'clock_in', 'Clock in', true], [$a['status'], $a['next_action'], $a['message'], $a['can_clock_in']]);
        $a = $find($week(), 'Late');
        $this->assertSame(['clock_in', false, 'Clock in opens at 07:45 PM'], [$a['next_action'], $a['can_clock_in'], $a['message']]);
        $this->assertSame('missed', $find($week(), 'Past')['status']);

        $this->postJson('/api/attendance/clock-in', ['shift_id' => $day->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertOk();
        $a = $find($week(), 'Day');
        $this->assertSame(['clocked_in', 'clock_out', 'Clock out', true], [$a['status'], $a['next_action'], $a['message'], $a['can_clock_out']]);
        $cur = $this->getJson('/api/shifts/current', $this->h())->assertOk();
        $cur->assertJsonPath('data.next.attendance.next_action', 'clock_out');

        $this->at('2026-12-24 12:00');
        $this->postJson('/api/attendance/clock-out', ['shift_id' => $day->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertOk();
        $this->assertSame(['completed', 'completed', 'Completed'], array_values(array_intersect_key($find($week(), 'Day'), array_flip(['status', 'next_action', 'message']))));
    }

    public function test_a_shift_that_ended_without_clock_out_is_still_offered_for_clock_out(): void
    {
        $s = $this->shift('2026-12-24', '08:00', '16:00');
        $this->at('2026-12-24 08:00');
        $this->postJson('/api/attendance/clock-in', ['shift_id' => $s->id, 'latitude' => 1, 'longitude' => 1, 'image' => $this->photo()], $this->h())->assertOk();

        $this->at('2026-12-24 18:00');
        $r = $this->getJson('/api/shifts/current', $this->h())->assertOk()->assertJsonCount(0, 'data.active');
        $r->assertJsonPath('data.needs_clock_out.0.id', $s->id)->assertJsonPath('data.needs_clock_out.0.attendance.next_action', 'clock_out');
    }
    public function test_clock_in_and_out_must_be_within_100m_of_a_site_of_the_day(): void
    {
        $company = Company::create(['name' => 'Acme']);
        $site = Site::create(['company_id' => $company->id, 'name' => 'Plant 1', 'latitude' => 24.8607, 'longitude' => 67.0011, 'status' => 'active']);
        $noGps = Site::create(['company_id' => $company->id, 'name' => 'Yard', 'status' => 'active']);
        // 2026-12-24 is a Thursday (day 4)
        RunsheetEntry::create(['runsheet_id' => $this->runsheet->id, 'site_id' => $site->id, 'day_of_week' => 4, 'tour_name' => 'T']);
        RunsheetEntry::create(['runsheet_id' => $this->runsheet->id, 'site_id' => $noGps->id, 'day_of_week' => 4, 'tour_name' => 'U']);
        $s = $this->shift('2026-12-24', '08:00', '16:00');
        $this->at('2026-12-24 08:00');

        // about 220 m north
        $far = ['shift_id' => $s->id, 'latitude' => 24.8627, 'longitude' => 67.0011, 'image' => $this->photo()];
        $msg = $this->postJson('/api/attendance/clock-in', $far, $this->h())->assertStatus(422)->assertJsonPath('code', 'outside_site_radius')->json('message');
        $this->assertStringContainsString('Plant 1', $msg);
        $this->assertSame(0, ShiftAttendance::count());

        // about 55 m away is fine
        $near = ['shift_id' => $s->id, 'latitude' => 24.8612, 'longitude' => 67.0011, 'image' => $this->photo()];
        $this->postJson('/api/attendance/clock-in', $near, $this->h())->assertOk();

        $this->postJson('/api/attendance/clock-out', $far, $this->h())->assertStatus(422)->assertJsonPath('code', 'outside_site_radius');
        $this->postJson('/api/attendance/clock-out', $near, $this->h())->assertOk();
    }

    public function test_site_coordinates_are_saved_from_the_admin_form_and_shown_by_the_api(): void
    {
        $this->assertSame(100, \App\Support\ShiftClock::SITE_RADIUS_METERS);
        $company = Company::create(['name' => 'Acme']);
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.sites.store'), ['company_id' => $company->id, 'name' => 'Gate', 'status' => 'active', 'latitude' => '24.8607343', 'longitude' => '67.0011364'])->assertRedirect();
        $site = Site::where('name', 'Gate')->firstOrFail();
        $this->assertEqualsWithDelta(24.8607343, $site->latitude, 0.0000001);
        $this->actingAs($admin)->post(route('admin.sites.store'), ['company_id' => $company->id, 'name' => 'Half', 'status' => 'active', 'latitude' => '24.8'])->assertSessionHasErrors('longitude');
        $this->getJson('/api/sites/'.$site->id, $this->h())->assertOk()->assertJsonPath('data.site.latitude', 24.8607343);
    }
}
