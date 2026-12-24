<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Crew;
use App\Models\CrewSchedule;
use App\Models\CrewShift;
use App\Models\Runsheet;
use App\Models\Site;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LocationHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $sara;
    protected Crew $crew;
    protected CrewShift $shift;
    protected Site $plant;
    protected string $tz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tz = date_default_timezone_get();
        config(['app.timezone' => 'America/Edmonton']);
        date_default_timezone_set('America/Edmonton');
        Storage::fake();
        $this->seed();
        $this->admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $this->sara = User::factory()->create(['name' => 'Sara']);
        $this->crew = Crew::create(['title' => 'Night Patrol']);
        $this->crew->users()->attach($this->sara);
        $this->plant = Site::create(['company_id' => Company::create(['name' => 'Acme'])->id, 'name' => 'Plant 1', 'latitude' => 53.5461, 'longitude' => -113.4938]);
        $schedule = CrewSchedule::create(['crew_id' => $this->crew->id, 'week_start_date' => '2026-12-21']);
        $this->shift = $schedule->shifts()->create(['type' => 'runsheet', 'runsheet_id' => Runsheet::create(['name' => 'A', 'day_times' => []])->id, 'date' => '2026-12-23', 'shift_name' => 'Night', 'start_time' => '20:00', 'end_time' => '06:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->tz);
        parent::tearDown();
    }

    protected function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'America/Edmonton'));
    }

    protected function phone(): array
    {
        return ['Authorization' => 'Bearer '.ApiToken::issue($this->sara, 't')[1], 'Accept' => 'application/json'];
    }

    public function test_every_point_remembers_crew_shift_site_and_status(): void
    {
        $here = ['latitude' => 53.5462, 'longitude' => -113.4939];
        $send = fn (array $p) => $this->postJson('/api/location', $p, $this->phone())->assertCreated();

        $this->at('2026-12-23 12:00');
        $send(['latitude' => 53.6, 'longitude' => -113.6])->assertJsonPath('data.location.status', 'off_shift')
            ->assertJsonPath('data.location.crew_id', $this->crew->id)->assertJsonPath('data.location.shift_id', null)->assertJsonPath('data.location.site_id', null);

        $this->at('2026-12-23 20:05');
        $send($here)->assertJsonPath('data.location.status', 'not_clocked_in')->assertJsonPath('data.location.shift_id', $this->shift->id)->assertJsonPath('data.location.site_id', $this->plant->id);

        // Clocking in and out save a point by themselves
        $this->at('2026-12-23 20:10:05.4');
        $this->post('/api/attendance/clock-in', $here + ['shift_id' => $this->shift->id, 'image' => UploadedFile::fake()->image('a.jpg')], $this->phone())->assertSuccessful();
        $this->assertSame(['on_shift', $this->shift->id], [UserLocation::latest('id')->first()->status, UserLocation::latest('id')->first()->shift_id]);

        // After midnight it is still the same night shift
        $this->at('2026-12-24 02:00');
        $send($here)->assertJsonPath('data.location.status', 'on_shift')->assertJsonPath('data.location.shift_id', $this->shift->id);

        $this->at('2026-12-24 05:30:05.4');
        $this->post('/api/attendance/clock-out', $here + ['shift_id' => $this->shift->id, 'image' => UploadedFile::fake()->image('a.jpg')], $this->phone())->assertSuccessful();
        $this->assertSame('on_shift', UserLocation::latest('id')->first()->status);

        $this->at('2026-12-24 05:40');
        $send($here)->assertJsonPath('data.location.status', 'off_shift')->assertJsonPath('data.location.shift_id', null);

        // The date and time are the server's; a time in the request is ignored
        $send($here + ['recorded_at' => '2026-12-20T02:00:00+05:00']);
        $this->postJson('/api/location/batch', ['locations' => [$here + ['recorded_at' => '2026-12-20T02:00:00+05:00'], $here]], $this->phone())->assertCreated();
        $this->assertSame(array_fill(0, 3, '2026-12-24 05:40:00'), UserLocation::latest('id')->limit(3)->get()->map->getRawOriginal('recorded_at')->all());
    }

    public function test_history_shows_the_route_of_a_past_day(): void
    {
        $add = fn (string $t, float $lat, float $lng, ?int $site = null, ?User $u = null) => UserLocation::create(['user_id' => ($u ?? $this->sara)->id, 'crew_id' => $this->crew->id,
            'shift_id' => $this->shift->id, 'site_id' => $site, 'latitude' => $lat, 'longitude' => $lng, 'status' => 'on_shift', 'recorded_at' => Carbon::parse($t)]);
        foreach (['20:00', '20:10', '20:20'] as $t) {
            $add("2026-12-23 $t", 53.5461, -113.4938, $this->plant->id);
        }
        $add('2026-12-23 20:22', 53.5500, -113.4938);
        $add('2026-12-23 20:24', 53.5550, -113.4938);
        $add('2026-12-23 23:00', 53.6000, -113.4938);          // after a gap: a new line
        $add('2026-12-25 10:00', 53.7, -113.5);                // another day

        $this->at('2027-01-25 09:00');                           // next month it is still there
        $url = fn (array $q) => route('admin.locations.history.data', $q);
        $day = ['from' => '2026-12-23', 'to' => '2026-12-23'];
        $this->actingAs($this->admin)->get(route('admin.locations.history', ['user' => $this->sara->id]))->assertOk()->assertSee('Location history');

        $u = $this->getJson($url(['user' => $this->sara->id] + $day))->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('shifts.0.id', $this->shift->id)->json('users.0');
        $this->assertSame(6, $u['points']);
        $this->assertCount(2, $u['path']);
        $this->assertSame([53.5461, -113.4938, '23 Dec, 8:00 PM'], $u['path'][0][0]);
        $this->assertSame(['Plant 1', 'On the way', 'On the way'], array_column($u['stops'], 'place'));
        $this->assertSame(['8:00 PM', '8:20 PM', 20], [$u['stops'][0]['from'], $u['stops'][0]['to'], $u['stops'][0]['minutes']]);
        $this->assertEqualsWithDelta(990, $u['distance_m'], 5);

        $this->getJson($url(['crew' => $this->crew->id, 'shift' => $this->shift->id, 'status' => 'on_shift'] + $day))->assertOk()->assertJsonCount(1, 'users');
        $this->getJson($url(['user' => $this->sara->id, 'status' => 'off_shift'] + $day))->assertOk()->assertJsonCount(0, 'users');
        $this->getJson($url($day))->assertStatus(422);
        $this->getJson($url(['user' => $this->sara->id, 'from' => '2026-11-01', 'to' => '2026-12-23']))->assertStatus(422);
        $this->getJson($url(['user' => $this->admin->id] + $day))->assertNotFound();

        // "Own data": only yourself, whatever the address asks for
        $me = User::factory()->permitted(['locations.view'])->create(['data_scope' => ['locations' => 'own']]);
        $this->actingAs($me)->getJson($url(['user' => $this->sara->id] + $day))->assertOk()->assertJsonCount(0, 'users');
        $this->getJson($url(['crew' => $this->crew->id] + $day))->assertNotFound();
        $this->get(route('admin.locations.history'))->assertOk()->assertDontSee('Sara');
        $this->actingAs(User::factory()->permitted(['crews.view'])->create())->getJson($url(['user' => $this->sara->id] + $day))->assertForbidden();
    }

    public function test_history_is_never_deleted_by_itself(): void
    {
        UserLocation::create(['user_id' => $this->sara->id, 'latitude' => 1, 'longitude' => 1, 'recorded_at' => now()->subDays(400)]);

        $this->artisan('schedule:list')->doesntExpectOutputToContain('locations:prune');
        $this->artisan('locations:prune')->assertFailed();
        $this->assertDatabaseCount('user_locations', 1);
        $this->artisan('locations:prune', ['--days' => 365])->assertSuccessful();
        $this->assertDatabaseCount('user_locations', 0);
    }
}
