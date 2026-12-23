<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Runsheet;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RunsheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUpWorld(): array
    {
        $this->seed();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $company = Company::create(['name' => 'Acme', 'status' => 'active', 'created_by' => $admin->id]);
        $a = Site::create(['company_id' => $company->id, 'name' => 'Mall', 'status' => 'active', 'created_by' => $admin->id]);
        $b = Site::create(['company_id' => $company->id, 'name' => 'Depot', 'status' => 'active', 'created_by' => $admin->id]);

        return [$admin, $a, $b];
    }

    protected function payload(array $entries, array $extra = []): array
    {
        $times = [];
        foreach (range(1, 7) as $n) {
            $times["start_{$n}"] = '08:00';
            $times["end_{$n}"] = '16:00';
        }

        return array_merge(['name' => 'Mobile Patrol Route', 'notes' => 'Weekly', 'entries' => $entries], $times, $extra);
    }

    public function test_a_runsheet_can_be_created_viewed_edited_and_deleted(): void
    {
        [$admin, $mall, $depot] = $this->setUpWorld();
        $this->actingAs($admin)->get(route('admin.runsheets.index'))->assertOk()->assertSee('No runsheets yet');
        $this->get(route('admin.runsheets.create'))->assertOk()->assertSee('Monday')->assertSee('Sunday')->assertSee('Mall');

        $this->post(route('admin.runsheets.store'), $this->payload([
            ['day_of_week' => 1, 'site_id' => $mall->id, 'tour_name' => 'Mall round 1', 'start_time' => '09:00', 'end_time' => '10:00'],
            ['day_of_week' => 1, 'site_id' => $mall->id, 'tour_name' => 'Mall round 2', 'start_time' => '', 'end_time' => ''],
            ['day_of_week' => 3, 'site_id' => $depot->id, 'tour_name' => 'Depot night', 'start_time' => '22:00', 'end_time' => '02:00'],
        ]))->assertRedirect(route('admin.runsheets.index'));

        $sheet = Runsheet::firstOrFail();
        $this->assertSame(3, $sheet->entries()->count());
        $this->assertSame('08:00', $sheet->dayStart(1));
        $this->assertSame([1, 2], $sheet->entries()->where('day_of_week', 1)->pluck('sequence')->all());

        $this->get(route('admin.runsheets.index'))->assertSee('Mobile Patrol Route')->assertSee('Recurring');
        $this->get(route('admin.runsheets.show', $sheet))->assertOk()->assertSee('Mall round 1')->assertSee('Depot night')->assertSee('4h 0m')->assertSee('No tours scheduled');

        // edit: keep one (same id), change it, add a new tour on Friday, remove the others
        $keep = $sheet->entries()->first();
        $this->get(route('admin.runsheets.edit', $sheet))->assertOk()->assertSee('Mall round 1');
        $this->put(route('admin.runsheets.update', $sheet), $this->payload([
            ['id' => $keep->id, 'day_of_week' => 1, 'site_id' => $depot->id, 'tour_name' => 'Renamed', 'start_time' => '09:30', 'end_time' => '10:30'],
            ['id' => '', 'day_of_week' => 5, 'site_id' => $mall->id, 'tour_name' => 'Friday extra', 'start_time' => '', 'end_time' => ''],
        ], ['name' => 'Route v2']))->assertRedirect(route('admin.runsheets.index'));

        $this->assertSame('Route v2', $sheet->fresh()->name);
        $this->assertSame(2, $sheet->entries()->count());
        $this->assertSame('Renamed', $keep->fresh()->tour_name);
        $this->assertSame($depot->id, $keep->fresh()->site_id);
        $this->assertSame(5, $sheet->entries()->where('tour_name', 'Friday extra')->value('day_of_week'));

        $this->delete(route('admin.runsheets.destroy', $sheet))->assertRedirect(route('admin.runsheets.index'));
        $this->assertDatabaseCount('runsheets', 0);
        $this->assertDatabaseCount('runsheet_entries', 0);
    }

    public function test_validation_and_foreign_entries(): void
    {
        [$admin, $mall] = $this->setUpWorld();
        $this->actingAs($admin);

        $this->post(route('admin.runsheets.store'), $this->payload([]))->assertSessionHasErrors('entries');
        $this->post(route('admin.runsheets.store'), $this->payload([['day_of_week' => 9, 'site_id' => 999, 'tour_name' => '']]))
            ->assertSessionHasErrors(['entries.0.day_of_week', 'entries.0.site_id', 'entries.0.tour_name']);
        $this->post(route('admin.runsheets.store'), ['name' => 'x', 'entries' => [['day_of_week' => 1, 'site_id' => $mall->id, 'tour_name' => 't']]])
            ->assertSessionHasErrors('start_1');

        // an entry id that belongs to another runsheet is never touched
        $other = Runsheet::create(['name' => 'Other', 'day_times' => []]);
        $foreign = $other->entries()->create(['site_id' => $mall->id, 'day_of_week' => 2, 'tour_name' => 'Mine not yours', 'sequence' => 1]);
        $mine = Runsheet::create(['name' => 'Mine', 'day_times' => []]);
        $this->put(route('admin.runsheets.update', $mine), $this->payload([['id' => $foreign->id, 'day_of_week' => 1, 'site_id' => $mall->id, 'tour_name' => 'Hijack']]))->assertRedirect();
        $this->assertSame('Mine not yours', $foreign->fresh()->tour_name);
        $this->assertSame(1, $mine->entries()->count());
    }

    public function test_permissions_and_scope_apply(): void
    {
        [$admin, $mall] = $this->setUpWorld();
        $sheet = Runsheet::create(['name' => 'Sheet', 'created_by' => $admin->id, 'day_times' => []]);

        $viewer = User::factory()->permitted(['runsheets.view'])->create();
        $this->actingAs($viewer)->get(route('admin.runsheets.show', $sheet))->assertOk();
        $this->get(route('admin.runsheets.create'))->assertForbidden();
        $this->get(route('admin.runsheets.edit', $sheet))->assertForbidden();
        $this->delete(route('admin.runsheets.destroy', $sheet))->assertForbidden();

        $own = User::factory()->permitted(['runsheets.view', 'runsheets.edit'])->create(['data_scope' => ['runsheets' => 'own']]);
        $this->actingAs($own)->get(route('admin.runsheets.edit', $sheet))->assertNotFound();
    }
}
