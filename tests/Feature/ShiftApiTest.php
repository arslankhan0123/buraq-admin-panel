<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Crew;
use App\Models\CrewSchedule;
use App\Models\Runsheet;
use App\Models\RunsheetEntry;
use App\Models\Site;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $worker;
    protected Crew $crew;
    protected Runsheet $runsheet;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Asia/Karachi']);
        $this->seed();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $this->worker = User::factory()->create();
        $this->crew = Crew::create(['title' => 'Night Patrol', 'created_by' => $admin->id]);
        $this->crew->users()->attach($this->worker->id);
        $this->runsheet = Runsheet::create(['name' => 'Route A', 'created_by' => $admin->id, 'day_times' => []]);
        $site = Site::create(['company_id' => Company::create(['name' => 'Acme', 'status' => 'active'])->id, 'name' => 'Mall', 'status' => 'active']);
        // 2026-12-24 is a Thursday (day 4)
        RunsheetEntry::create(['runsheet_id' => $this->runsheet->id, 'site_id' => $site->id, 'day_of_week' => 4, 'tour_name' => 'Thursday round', 'start_time' => '20:00', 'end_time' => '23:00', 'sequence' => 1]);
        RunsheetEntry::create(['runsheet_id' => $this->runsheet->id, 'site_id' => $site->id, 'day_of_week' => 5, 'tour_name' => 'Friday round', 'sequence' => 1]);
    }

    protected function shift(string $date, string $start, string $end, string $name): void
    {
        $monday = Carbon::parse($date)->startOfWeek();
        $schedule = CrewSchedule::firstOrCreate(['crew_id' => $this->crew->id, 'week_start_date' => $monday->toDateString()]);
        $schedule->shifts()->create(['type' => 'runsheet', 'runsheet_id' => $this->runsheet->id, 'date' => $date, 'shift_name' => $name, 'start_time' => $start, 'end_time' => $end]);
    }

    protected function at(string $localTime): void
    {
        Carbon::setTestNow(Carbon::parse($localTime, 'Asia/Karachi'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function login(?User $user = null): array
    {
        [, $plain] = ApiToken::issue($user ?? $this->worker, 'test');

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_requires_a_token(): void
    {
        $this->getJson('/api/shifts/current')->assertUnauthorized();
        $this->getJson('/api/shifts')->assertUnauthorized();
    }

    public function test_day_shift_is_active_inside_its_hours_and_next_otherwise(): void
    {
        $this->shift('2026-12-24', '08:00', '16:00', 'Day');
        $this->shift('2026-12-24', '20:00', '06:00', 'Night');
        $h = $this->login();

        $this->at('2026-12-24 10:30');
        $r = $this->getJson('/api/shifts/current', $h)->assertOk()->assertJsonPath('data.crew.title', 'Night Patrol')->assertJsonCount(1, 'data.active');
        $r->assertJsonPath('data.active.0.name', 'Day')->assertJsonPath('data.active.0.is_overnight', false)
            ->assertJsonPath('data.active.0.minutes_left', 330)->assertJsonPath('data.next.name', 'Night');

        $this->at('2026-12-24 17:00');
        $this->getJson('/api/shifts/current', $h)->assertJsonCount(0, 'data.active')->assertJsonPath('data.next.name', 'Night')
            ->assertJsonPath('data.next.starts_in_minutes', 180);
    }

    public function test_night_shift_started_yesterday_is_still_active_after_midnight(): void
    {
        $this->shift('2026-12-24', '20:00', '06:00', 'Night');
        $h = $this->login();

        $this->at('2026-12-24 22:00');
        $this->getJson('/api/shifts/current', $h)->assertJsonPath('data.active.0.name', 'Night');

        // 25 Dec, 02:00: the shift belongs to the 24th but is still running
        $this->at('2026-12-25 02:00');
        $r = $this->getJson('/api/shifts/current', $h)->assertJsonCount(1, 'data.active');
        $r->assertJsonPath('data.active.0.date', '2026-12-24')->assertJsonPath('data.active.0.end_date', '2026-12-25')
            ->assertJsonPath('data.active.0.is_overnight', true)->assertJsonPath('data.active.0.duration_minutes', 600)
            ->assertJsonPath('data.active.0.status', 'active')->assertJsonPath('data.active.0.minutes_left', 240)
            ->assertJsonPath('data.active.0.start_at', '2026-12-24T20:00:00+05:00')->assertJsonPath('data.active.0.end_at', '2026-12-25T06:00:00+05:00');

        $this->at('2026-12-25 06:30');
        $this->getJson('/api/shifts/current', $h)->assertJsonCount(0, 'data.active');
    }

    public function test_runsheet_tours_are_those_of_the_day_the_shift_starts(): void
    {
        $this->shift('2026-12-24', '20:00', '06:00', 'Night');   // Thursday
        $this->at('2026-12-25 01:00');                           // Friday early morning
        $tours = $this->getJson('/api/shifts/current', $this->login())->json('data.active.0.runsheet');

        $this->assertSame('Route A', $tours['name']);
        $this->assertSame(['Thursday round'], array_column($tours['tours'], 'tour_name'));
        $this->assertSame('Mall', $tours['tours'][0]['site']['name']);
    }

    public function test_list_is_the_current_week_in_the_system_timezone(): void
    {
        $this->shift('2026-12-20', '08:00', '16:00', 'Last Sunday');   // previous week
        $this->shift('2026-12-21', '08:00', '16:00', 'Monday');
        $this->shift('2026-12-24', '20:00', '06:00', 'Night');
        $this->shift('2026-12-27', '08:00', '16:00', 'Sunday');
        $this->shift('2026-12-28', '08:00', '16:00', 'Next Monday');   // next week
        $this->at('2026-12-25 01:00');
        $h = $this->login();

        $r = $this->getJson('/api/shifts', $h)->assertOk()->assertJsonPath('data.count', 3)
            ->assertJsonPath('data.week_start', '2026-12-21')->assertJsonPath('data.week_end', '2026-12-27')->assertJsonPath('data.timezone', 'Asia/Karachi');
        $this->assertSame(['Monday', 'Night', 'Sunday'], array_column($r->json('data.shifts'), 'name'));
        $this->assertSame(['ended', 'active', 'upcoming'], array_column($r->json('data.shifts'), 'status'));

        // 00:30 on Monday 28th in Karachi is still Sunday evening in UTC; the week follows the system timezone
        $this->at('2026-12-28 00:30');
        $this->getJson('/api/shifts', $h)->assertJsonPath('data.week_start', '2026-12-28')->assertJsonPath('data.count', 1);
    }

    public function test_only_own_crew_and_users_without_crew(): void
    {
        $this->shift('2026-12-24', '08:00', '16:00', 'Mine');
        $other = Crew::create(['title' => 'Other', 'created_by' => $this->crew->created_by]);
        $sched = CrewSchedule::create(['crew_id' => $other->id, 'week_start_date' => '2026-12-21']);
        $sched->shifts()->create(['type' => 'runsheet', 'runsheet_id' => $this->runsheet->id, 'date' => '2026-12-24', 'shift_name' => 'Not mine', 'start_time' => '08:00', 'end_time' => '16:00']);

        $this->at('2026-12-24 09:00');
        $r = $this->getJson('/api/shifts', $this->login())->assertJsonPath('data.count', 1);
        $this->assertSame('Mine', $r->json('data.shifts.0.name'));

        $loner = User::factory()->create();
        $this->getJson('/api/shifts/current', $this->login($loner))->assertOk()->assertJsonPath('data.crew', null)->assertJsonCount(0, 'data.active');
        $this->getJson('/api/shifts', $this->login($loner))->assertOk()->assertJsonPath('data.count', 0);
    }
}
