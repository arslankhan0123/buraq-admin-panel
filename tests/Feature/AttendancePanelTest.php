<?php

namespace Tests\Feature;

use App\Models\Crew;
use App\Models\CrewSchedule;
use App\Models\Runsheet;
use App\Models\ShiftAttendance;
use App\Models\User;
use App\Support\AttendanceReport;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendancePanelTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $ali;
    protected User $bilal;
    protected Crew $crew;
    protected Runsheet $rs;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Asia/Karachi']);
        Carbon::setTestNow(Carbon::parse('2026-12-26 12:00', 'Asia/Karachi')); // Saturday of the week of 21 Dec
        Storage::fake();
        $this->seed();
        $this->admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        [$this->ali, $this->bilal] = [User::factory()->create(['name' => 'Ali']), User::factory()->create(['name' => 'Bilal'])];
        $this->crew = Crew::create(['title' => 'Night Patrol', 'created_by' => $this->admin->id]);
        $this->crew->users()->attach([$this->ali->id, $this->bilal->id]);
        $this->rs = Runsheet::create(['name' => 'Route A', 'created_by' => $this->admin->id, 'day_times' => []]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function work(User $u, string $date, string $start, string $end, string $in, string $out, int $adjust = 0)
    {
        $sch = CrewSchedule::firstOrCreate(['crew_id' => $this->crew->id, 'week_start_date' => Carbon::parse($date)->startOfWeek()->toDateString()]);
        $shift = $sch->shifts()->firstOrCreate(['date' => $date, 'start_time' => $start, 'end_time' => $end], ['type' => 'runsheet', 'runsheet_id' => $this->rs->id, 'shift_name' => "$start shift"]);

        return ShiftAttendance::create([
            'crew_shift_id' => $shift->id, 'user_id' => $u->id, 'clock_in_at' => Carbon::parse($in, 'Asia/Karachi'),
            'clock_out_at' => $out ? Carbon::parse($out, 'Asia/Karachi') : null, 'status' => $out ? 'completed' : 'active', 'manual_adjustment' => $adjust,
        ]);
    }

    public function test_hours_are_split_into_day_and_night_shifts_per_user(): void
    {
        // Ali: a 8h day shift (7h55 worked) and a night shift 24th 20:00 to 25th 06:00 (10h worked) + 15 min adjustment
        $this->work($this->ali, '2026-12-23', '08:00', '16:00', '2026-12-23 08:05', '2026-12-23 16:00');
        $this->work($this->ali, '2026-12-24', '20:00', '06:00', '2026-12-24 19:50', '2026-12-25 05:50', 15);
        // Bilal only clocked in to the day shift on the 23rd and has not clocked out; he missed the night shift
        $this->work($this->bilal, '2026-12-23', '08:00', '16:00', '2026-12-23 08:00', '');

        [$from, $to] = AttendanceReport::period('current_week', null, null);
        $this->assertSame('2026-12-21', $from->toDateString());
        $sum = AttendanceReport::summary($from, $to);
        $ali = $sum['rows']->firstWhere(fn ($r) => $r['user']->id === $this->ali->id);
        $bilal = $sum['rows']->firstWhere(fn ($r) => $r['user']->id === $this->bilal->id);

        $this->assertSame(475, $ali['day']);            // 7h55
        $this->assertSame(600 + 15, $ali['night']);     // 10h + 15 adjustment, counted as night
        $this->assertSame(475 + 615, $ali['total']);
        $this->assertSame(2, $ali['attended']);
        $this->assertSame(0, $ali['missed']);
        $this->assertSame(1, $bilal['open']);
        $this->assertSame(1, $bilal['missed']);         // the night shift ended and he never clocked in
        $this->assertSame(0, $bilal['total']);
        $this->assertSame(1090, $sum['totals']['total']);
        $this->assertSame(2 * 480 + 2 * 600, $sum['totals']['scheduled']);
    }

    public function test_attendance_page_and_adjust_and_delete(): void
    {
        $a = $this->work($this->ali, '2026-12-24', '20:00', '06:00', '2026-12-24 19:50', '2026-12-25 05:50');
        $a->update(['clock_in_image' => 'attendance/1/in/x.jpg']);
        Storage::put('attendance/1/in/x.jpg', 'img');

        $this->actingAs($this->admin)->get(route('admin.attendance.index', ['range' => 'current_week']))->assertOk()->assertSee('Hours per user')->assertSee('Ali')->assertSee('Night')->assertSee('10h 0m');
        $this->get(route('admin.attendance.image', [$a, 'in']))->assertOk();
        $this->get(route('admin.attendance.image', [$a, 'out']))->assertNotFound();

        $this->put(route('admin.attendance.update', $a), ['manual_adjustment' => -30, 'admin_note' => 'left early'])->assertRedirect(route('admin.attendance.index'));
        $this->assertSame(570, $a->fresh()->payableMinutes());
        $this->put(route('admin.attendance.update', $a), ['manual_adjustment' => 99999])->assertSessionHasErrors('manual_adjustment');

        $this->delete(route('admin.attendance.destroy', $a))->assertRedirect();
        $this->assertSame(0, ShiftAttendance::count());
        Storage::assertMissing('attendance/1/in/x.jpg');
    }

    public function test_filters_and_permissions(): void
    {
        $this->work($this->ali, '2026-12-23', '08:00', '16:00', '2026-12-23 08:00', '2026-12-23 16:00');
        $this->work($this->bilal, '2026-12-23', '08:00', '16:00', '2026-12-23 08:00', '2026-12-23 12:00');

        $this->actingAs($this->admin)->get(route('admin.attendance.index', ['user_id' => $this->bilal->id]))->assertOk()->assertSee('Bilal')->assertDontSee('Completed</span></td>'.'Ali', false);
        $this->assertSame(1, AttendanceReport::records(Carbon::parse('2026-12-21'), Carbon::parse('2026-12-27'), $this->ali->id)->count());
        $this->assertSame(0, AttendanceReport::records(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))->count());

        $viewer = User::factory()->permitted(['attendance.view'])->create();
        $this->actingAs($viewer)->get(route('admin.attendance.index'))->assertOk()->assertDontSee('Adjust hours"', false);
        $a = ShiftAttendance::first();
        $this->get(route('admin.attendance.edit', $a))->assertForbidden();
        $this->delete(route('admin.attendance.destroy', $a))->assertForbidden();
        $nobody = User::factory()->permitted(['users.view'])->create();
        $this->actingAs($nobody)->get(route('admin.attendance.index'))->assertForbidden();
    }

    public function test_page_defaults_to_today(): void
    {
        $this->actingAs($this->admin)->get(route('admin.attendance.index'))->assertOk()
            ->assertSee('<option value="today" selected>', false)->assertSee('<details class="card acc"', false);
    }

    public function test_own_data_access_shows_only_my_attendance(): void
    {
        $mine = $this->work($this->ali, '2026-12-23', '08:00', '16:00', '2026-12-23 08:00', '2026-12-23 16:00');
        $theirs = $this->work($this->bilal, '2026-12-23', '08:00', '16:00', '2026-12-23 08:00', '2026-12-23 12:00');
        Storage::put('in.jpg', 'img');
        ShiftAttendance::query()->update(['clock_in_image' => 'in.jpg']);
        $this->ali->update(['permissions' => ['attendance.view', 'attendance.edit', 'attendance.delete'], 'data_scope' => ['attendance' => 'own']]);

        // even when the URL asks for somebody else
        $this->actingAs($this->ali->fresh())->get(route('admin.attendance.index', ['range' => 'current_week', 'user_id' => $this->bilal->id]))
            ->assertOk()->assertSee('Ali')->assertDontSee('Bilal')->assertDontSee('name="user_id"', false)->assertDontSee('name="crew_id"', false)
            ->assertViewHas('summary', fn ($s) => $s['rows']->count() === 1 && $s['totals']['total'] === 480);
        $this->get(route('admin.attendance.image', [$mine, 'in']))->assertOk();
        $this->get(route('admin.attendance.image', [$theirs, 'in']))->assertNotFound();
        $this->get(route('admin.attendance.edit', $theirs))->assertNotFound();
        $this->put(route('admin.attendance.update', $theirs), ['manual_adjustment' => 5])->assertNotFound();
        $this->delete(route('admin.attendance.destroy', $theirs))->assertNotFound();

        $this->ali->update(['data_scope' => ['attendance' => 'all']]);
        $this->actingAs($this->ali->fresh())->get(route('admin.attendance.index', ['range' => 'current_week']))->assertOk()->assertSee('Bilal')->assertSee('name="user_id"', false);
    }

    public function test_attendance_data_access_is_saved_from_the_user_form(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->ali))->assertOk()->assertSee('name="data_scope[attendance]"', false)->assertSee('Only my own attendance');
        $this->put(route('admin.users.update', $this->ali), ['name' => 'Ali', 'email' => $this->ali->email, 'role' => $this->ali->role, 'status' => 'active',
            'permissions' => ['attendance.view'], 'data_scope' => ['attendance' => 'own']])->assertSessionHasNoErrors();
        $this->assertTrue($this->ali->fresh()->ownsOnly('attendance'));
    }
}
