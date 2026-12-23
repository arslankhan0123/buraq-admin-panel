<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Crew;
use App\Models\Site;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrewTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        $this->seed();

        return User::where('email', 'admin@buraq.test')->firstOrFail();
    }

    public function test_crews_can_be_added_viewed_edited_and_deleted(): void
    {
        $admin = $this->admin();
        [$a, $b, $c] = [User::factory()->create(['name' => 'Arslan']), User::factory()->create(['name' => 'Bilal']), User::factory()->create(['name' => 'Chand'])];

        $this->actingAs($admin)->get(route('admin.crews.index'))->assertOk()->assertSee('No crews yet');
        $this->get(route('admin.crews.create'))->assertOk()->assertSee('Arslan')->assertDontSee('admin@buraq.test');

        $this->post(route('admin.crews.store'), ['title' => 'Night Patrol', 'description' => 'After 10pm', 'users' => [$a->id, $b->id]])->assertRedirect(route('admin.crews.index'));
        $crew = Crew::firstOrFail();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $crew->users()->pluck('users.id')->all());

        $this->get(route('admin.crews.index'))->assertSee('Night Patrol')->assertSee('2 users');
        $this->get(route('admin.crews.show', $crew))->assertOk()->assertSee('Arslan')->assertSee('Bilal')->assertDontSee('Chand');

        $this->put(route('admin.crews.update', $crew), ['title' => 'Night Patrol 2', 'users' => [$b->id, $c->id]])->assertRedirect(route('admin.crews.index'));
        $this->assertSame('Night Patrol 2', $crew->fresh()->title);
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $crew->users()->pluck('users.id')->all());

        $this->delete(route('admin.crews.destroy', $crew))->assertRedirect(route('admin.crews.index'));
        $this->assertDatabaseCount('crews', 0);
        $this->assertDatabaseCount('crew_user', 0);
        $this->assertNotNull($b->fresh());   // the users stay
    }

    public function test_a_user_cannot_be_in_two_crews(): void
    {
        $admin = $this->admin();
        $arslan = User::factory()->create(['name' => 'Arslan']);
        $first = Crew::create(['title' => 'Alpha']);
        $first->users()->attach($arslan);

        $this->actingAs($admin)->post(route('admin.crews.store'), ['title' => 'Bravo', 'users' => [$arslan->id]])
            ->assertSessionHasErrors('users');
        $this->assertStringContainsString('Arslan is already assigned to “Alpha”', session('errors')->first('users'));
        $this->assertDatabaseMissing('crews', ['title' => 'Bravo']);

        $second = Crew::create(['title' => 'Charlie']);
        $this->put(route('admin.crews.update', $second), ['title' => 'Charlie', 'users' => [$arslan->id]])->assertSessionHasErrors('users');

        // the same crew can keep its own member when edited
        $this->put(route('admin.crews.update', $first), ['title' => 'Alpha 2', 'users' => [$arslan->id]])->assertRedirect();
        $this->assertSame(1, $first->users()->count());

        // the form marks the user as taken
        $this->get(route('admin.crews.edit', $second))->assertSee('In Alpha 2');
    }

    public function test_master_admins_cannot_join_and_permissions_apply(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.crews.store'), ['title' => 'X', 'users' => [$admin->id]])->assertSessionHasErrors('users');

        $viewer = User::factory()->permitted(['crews.view'])->create();
        $crew = Crew::create(['title' => 'Alpha', 'created_by' => $admin->id]);
        $this->actingAs($viewer)->get(route('admin.crews.index'))->assertOk()->assertDontSee(route('admin.crews.create'), false);
        $this->get(route('admin.crews.show', $crew))->assertOk();
        $this->get(route('admin.crews.create'))->assertForbidden();
        $this->get(route('admin.crews.edit', $crew))->assertForbidden();
        $this->delete(route('admin.crews.destroy', $crew))->assertForbidden();

        $own = User::factory()->permitted(['crews.view', 'crews.edit'])->create(['data_scope' => ['crews' => 'own']]);
        $this->actingAs($own)->get(route('admin.crews.edit', $crew))->assertNotFound();
    }

    public function test_the_location_button_counts_and_shows_only_the_crews_people(): void
    {
        $admin = $this->admin();
        [$on, $off, $other] = [User::factory()->create(['name' => 'Arslan']), User::factory()->create(['name' => 'Bilal']), User::factory()->create(['name' => 'Chand'])];
        $crew = Crew::create(['title' => 'Night Patrol']);
        $crew->users()->attach([$on->id, $off->id]);
        $empty = Crew::create(['title' => 'Empty']);
        $company = Company::create(['name' => 'Acme']);
        Site::create(['company_id' => $company->id, 'name' => 'Plant 1', 'latitude' => 53.5461, 'longitude' => -113.4938]);

        foreach ([[$on, 1], [$on, 2], [$off, 30], [$other, 1]] as [$user, $minutes]) {
            UserLocation::create(['user_id' => $user->id, 'latitude' => 53.5461, 'longitude' => -113.4938, 'recorded_at' => now()->subMinutes($minutes)]);
        }

        $this->actingAs($admin)->get(route('admin.crews.index'))->assertOk()
            ->assertSee('Live location of Night Patrol, 1 online')->assertSee('Live location of Empty, 0 online');
        $this->getJson(route('admin.locations.crews'))->assertOk()->assertExactJson(['counts' => [(string) $crew->id => 1]]);

        $this->get(route('admin.locations.index', ['crew' => $crew->id]))->assertOk()->assertSee('Night Patrol')->assertSee('Back to crews');
        $data = $this->getJson(route('admin.locations.data', ['crew' => $crew->id]))->assertOk()->assertJsonPath('online', 1)
            ->assertJsonPath('users.0.location.place', 'At Plant 1')->json('users');
        $this->assertSame(['Arslan', 'Bilal'], array_column($data, 'name'));
        $this->assertCount(0, $this->getJson(route('admin.locations.data', ['crew' => $empty->id]))->json('users'));
        $this->getJson(route('admin.locations.data', ['crew' => 9999]))->assertNotFound();

        // Without the live locations permission there is no button and no counts
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['crews.view']]);
        $this->actingAs($staff)->get(route('admin.crews.index'))->assertOk()->assertDontSee('Live location of');
        $this->getJson(route('admin.locations.crews'))->assertForbidden();

        // "Own data" for crews: somebody else's crew stays hidden on the map too
        $own = User::factory()->create(['role' => 'staff', 'permissions' => ['crews.view', 'locations.view'], 'data_scope' => ['crews' => 'own']]);
        $this->actingAs($own)->getJson(route('admin.locations.data', ['crew' => $crew->id]))->assertNotFound();
        $this->getJson(route('admin.locations.crews'))->assertOk()->assertExactJson(['counts' => []]);
    }
}
