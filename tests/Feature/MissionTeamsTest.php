<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\GuardianConsent;
use App\Models\MissionTeam;
use App\Models\MissionTeamMember;
use App\Models\MissionUpdate;
use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MissionTeamsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'super_admin', ?int $unitId = null): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    private function team(array $overrides = []): MissionTeam
    {
        return MissionTeam::query()->create(array_merge([
            'name' => 'Karamoja Outreach',
            'location' => 'Kotido',
            'status' => 'active',
            'prayer_points' => "Safe travel\nOpen hearts",
        ], $overrides));
    }

    private function member(MissionTeam $team, ?User $user = null): User
    {
        $user ??= User::factory()->create(['name' => 'Private Youth Name']);
        MissionTeamMember::query()->create(['mission_team_id' => $team->id, 'user_id' => $user->id, 'role' => 'member']);

        return $user;
    }

    // Public pages

    public function test_public_missions_page_lists_visible_teams_without_member_names(): void
    {
        $team = $this->team();
        $this->member($team);
        $this->team(['name' => 'Old Archived Team', 'status' => 'archived']);

        $this->get(route('public.missions'))
            ->assertOk()
            ->assertSee('Karamoja Outreach')
            ->assertDontSee('Old Archived Team')
            ->assertDontSee('Private Youth Name');
    }

    public function test_team_page_shows_prayer_points_and_only_approved_stories(): void
    {
        $team = $this->team();
        $author = $this->member($team);
        MissionUpdate::query()->create(['mission_team_id' => $team->id, 'user_id' => $author->id, 'kind' => 'story', 'title' => 'Approved Story', 'body' => 'Good news', 'status' => 'approved', 'reviewed_at' => now()]);
        MissionUpdate::query()->create(['mission_team_id' => $team->id, 'user_id' => $author->id, 'kind' => 'story', 'title' => 'Pending Story', 'body' => 'Not yet', 'status' => 'pending']);
        MissionUpdate::query()->create(['mission_team_id' => $team->id, 'user_id' => $author->id, 'kind' => 'report', 'title' => 'Internal Report', 'body' => 'Numbers', 'status' => 'approved', 'reviewed_at' => now()]);

        $this->get(route('public.missions.show', $team))
            ->assertOk()
            ->assertSee('Safe travel')
            ->assertSee('Open hearts')
            ->assertSee('Approved Story')
            ->assertDontSee('Pending Story')
            ->assertDontSee('Internal Report')
            ->assertDontSee('Private Youth Name');
    }

    public function test_archived_team_page_is_not_public(): void
    {
        $this->get(route('public.missions.show', $this->team(['status' => 'archived'])))->assertNotFound();
    }

    // Youth submissions

    public function test_member_can_submit_a_story_that_waits_for_review(): void
    {
        $team = $this->team();
        $user = $this->member($team);

        $this->actingAs($user)->get(route('youth.missions'))->assertOk()->assertSee('Karamoja Outreach');

        $this->actingAs($user)->post(route('youth.missions.updates.store', $team), [
            'kind' => 'story', 'title' => 'Day one', 'body' => 'We arrived safely.', 'people_reached' => 50,
        ])->assertRedirect(route('youth.missions'));

        $update = MissionUpdate::query()->firstOrFail();
        $this->assertSame('pending', $update->status);
        $this->assertNull($update->people_reached, 'People reached is only recorded on reports.');
        $this->get(route('public.missions.show', $team))->assertDontSee('Day one');
    }

    public function test_non_member_cannot_submit_to_a_team(): void
    {
        $team = $this->team();

        $this->actingAs(User::factory()->create())->post(route('youth.missions.updates.store', $team), [
            'kind' => 'story', 'title' => 'Sneaky', 'body' => 'Not on the team',
        ])->assertForbidden();

        $this->assertDatabaseCount('mission_updates', 0);
    }

    // Admin

    public function test_admin_can_create_a_team_and_add_a_member_by_email(): void
    {
        $admin = $this->admin();
        $youth = User::factory()->create(['email' => 'youth@example.org']);

        $this->actingAs($admin)->post(route('admin.missions.teams.store'), [
            'name' => 'Gulu Medical Mission', 'status' => 'forming', 'starts_on' => '2027-01-10', 'ends_on' => '2027-01-20',
        ])->assertRedirect(route('admin.missions.index'));

        $team = MissionTeam::query()->where('name', 'Gulu Medical Mission')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.missions.members.store', $team), ['member' => 'Youth@Example.org', 'role' => 'leader'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('mission_team_members', ['mission_team_id' => $team->id, 'user_id' => $youth->id, 'role' => 'leader']);
        $this->actingAs($admin)->get(route('admin.missions.index'))->assertOk()->assertSee('Gulu Medical Mission');
    }

    public function test_teen_without_guardian_consent_cannot_be_added_to_a_team(): void
    {
        config(['cou_auth.require_guardian_consent' => true]);
        $teen = User::factory()->create(['email' => 'teen@example.org']);
        YouthProfile::create(['user_id' => $teen->id, 'date_of_birth' => now()->subYears(15), 'age_category' => 'teen', 'interests' => []]);
        GuardianConsent::create(['user_id' => $teen->id, 'guardian_name' => 'Parent', 'relationship' => 'Mother', 'guardian_phone' => '256701300400', 'status' => 'pending']);
        $team = $this->team();

        $this->actingAs($this->admin())->post(route('admin.missions.members.store', $team), ['member' => 'teen@example.org', 'role' => 'member'])
            ->assertSessionHasErrors('member');

        $this->assertDatabaseCount('mission_team_members', 0);
    }

    public function test_approving_a_story_publishes_it(): void
    {
        $team = $this->team();
        $author = $this->member($team);
        $story = MissionUpdate::query()->create(['mission_team_id' => $team->id, 'user_id' => $author->id, 'kind' => 'story', 'title' => 'Church Planted', 'body' => 'A new fellowship began.', 'status' => 'pending']);

        $this->actingAs($this->admin())->get(route('admin.missions.index'))->assertOk()->assertSee('Church Planted');

        $this->actingAs($this->admin())->put(route('admin.missions.updates.review', $story), ['status' => 'approved'])
            ->assertSessionHasNoErrors();

        $this->assertSame('approved', $story->fresh()->status);
        $this->get(route('public.missions.show', $team))->assertSee('Church Planted');
        $this->get(route('public.missions'))->assertSee('Church Planted');
    }

    public function test_scoped_admin_cannot_manage_another_units_team(): void
    {
        $mine = OrganisationUnit::query()->create(['name' => 'Mine Parish', 'type' => 'parish']);
        $other = OrganisationUnit::query()->create(['name' => 'Other Parish', 'type' => 'parish']);
        $admin = $this->admin('parish_admin', $mine->id);
        $foreign = $this->team(['name' => 'Foreign Team', 'organisation_unit_id' => $other->id]);
        $this->team(['name' => 'Home Team', 'organisation_unit_id' => $mine->id]);

        $this->actingAs($admin)->get(route('admin.missions.index'))
            ->assertOk()
            ->assertSee('Home Team')
            ->assertDontSee('Foreign Team');

        $this->actingAs($admin)->put(route('admin.missions.teams.update', $foreign), ['name' => 'Hijacked', 'status' => 'active'])
            ->assertForbidden();
        $this->actingAs($admin)->post(route('admin.missions.members.store', $foreign), ['member' => 'x@example.org', 'role' => 'member'])
            ->assertForbidden();
    }

    public function test_events_manager_can_open_missions(): void
    {
        $this->actingAs($this->admin('events_manager'))->get(route('admin.missions.index'))->assertOk();
    }
}
