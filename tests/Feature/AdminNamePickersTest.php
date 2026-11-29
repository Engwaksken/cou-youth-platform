<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LifeGroup;
use App\Models\MissionTeam;
use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin forms pick church units and people by name rather than by typing ID numbers. */
class AdminNamePickersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'super_admin', ?int $unitId = null, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    public function test_admin_forms_no_longer_ask_for_id_numbers(): void
    {
        $admin = $this->admin();
        OrganisationUnit::query()->create(['name' => 'St Paul Parish', 'type' => 'parish']);

        foreach (['admin.events.index', 'admin.content.index', 'admin.life-groups.index', 'admin.missions.index', 'admin.academy.index', 'admin.surveys.index', 'admin.notifications.index'] as $route) {
            $this->actingAs($admin)->get(route($route))
                ->assertOk()
                ->assertDontSee('unit ID')
                ->assertDontSee('user ID')
                ->assertSee('St Paul Parish (Parish)');
        }
    }

    public function test_super_admin_gets_all_church_but_scoped_admin_only_sees_their_units(): void
    {
        $diocese = OrganisationUnit::query()->create(['name' => 'Mukono Diocese', 'type' => 'diocese']);
        OrganisationUnit::query()->create(['name' => 'Seeta Parish', 'type' => 'parish', 'parent_id' => $diocese->id]);
        OrganisationUnit::query()->create(['name' => 'Far Away Diocese', 'type' => 'diocese']);

        $this->actingAs($this->admin())->get(route('admin.events.index'))
            ->assertSee('All Church')
            ->assertSee('Far Away Diocese');

        $this->actingAs($this->admin('diocesan_admin', $diocese->id))->get(route('admin.events.index'))
            ->assertOk()
            ->assertSee('Mukono Diocese (Diocese)')
            ->assertSee('Seeta Parish (Parish)')
            ->assertDontSee('Far Away Diocese')
            ->assertSee('Select a church unit');
    }

    public function test_mission_coordinator_is_chosen_by_name_and_shown_in_the_list(): void
    {
        $admin = $this->admin();
        $coordinator = $this->admin('events_manager', null, ['name' => 'Rev. Grace Namuli', 'email' => 'grace@example.org']);
        $youth = User::factory()->create(['name' => 'Plain Youth Member']);

        $this->actingAs($admin)->get(route('admin.missions.index'))
            ->assertOk()
            ->assertSee('Rev. Grace Namuli (grace@example.org)')
            ->assertDontSee('Plain Youth Member', 'Coordinators come from staff, not every member.');

        $this->actingAs($admin)->post(route('admin.missions.teams.store'), [
            'name' => 'Jinja Outreach', 'status' => 'forming', 'coordinator_id' => $coordinator->id,
        ])->assertSessionHasNoErrors();

        $team = MissionTeam::query()->firstOrFail();
        $this->assertSame($coordinator->id, (int) $team->coordinator_id);
        $this->actingAs($admin)->get(route('admin.missions.index'))->assertSee('Coordinator: Rev. Grace Namuli');
    }

    public function test_life_group_leader_can_be_any_member_and_is_shown_by_name(): void
    {
        $admin = $this->admin();
        $leader = User::factory()->create(['name' => 'Moses Leader']);
        YouthProfile::create(['user_id' => $leader->id, 'date_of_birth' => now()->subYears(25), 'age_category' => 'young_adult', 'interests' => []]);
        LifeGroup::query()->create(['name' => 'Tuesday Group', 'leader_user_id' => $leader->id, 'member_limit' => 10, 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.life-groups.index'))
            ->assertOk()
            ->assertSee('<option value="'.$leader->id.'" selected', false)
            ->assertSee('Moses Leader');
    }
}
