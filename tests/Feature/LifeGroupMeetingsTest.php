<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LifeGroup;
use App\Models\LifeGroupMember;
use App\Models\User;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Concept module 3: leaders record meetings and attendance; teens only join groups with an adult leader. */
class LifeGroupMeetingsTest extends TestCase
{
    use RefreshDatabase;

    private function youth(string $category = 'youth'): User
    {
        $user = User::factory()->create();
        YouthProfile::create([
            'user_id' => $user->id,
            'date_of_birth' => $category === 'teen' ? now()->subYears(15) : now()->subYears(22),
            'age_category' => $category,
            'interests' => [],
        ]);

        return $user;
    }

    public function test_leader_records_a_meeting_and_unmarked_members_count_as_absent(): void
    {
        $leader = $this->youth();
        $group = LifeGroup::create(['name' => 'Abide', 'member_limit' => 12, 'is_active' => true, 'leader_user_id' => $leader->id]);
        [$ann, $ben] = [$this->youth(), $this->youth()];
        foreach ([$leader, $ann, $ben] as $member) {
            LifeGroupMember::create(['life_group_id' => $group->id, 'user_id' => $member->id, 'status' => 'active']);
        }

        $this->actingAs($leader)->get(route('youth.life-groups'))->assertOk()->assertSee('Meetings &amp; attendance', false);
        $this->get(route('life-groups.meetings.index', $group))->assertOk()->assertSee('Record a meeting');

        $this->post(route('life-groups.meetings.store', $group), [
            'held_on' => now()->toDateString(),
            'topic' => 'John 15',
            'attendance' => [$leader->id => 'present', $ann->id => 'excused'],
        ])->assertRedirect(route('life-groups.meetings.index', $group));

        $this->assertDatabaseHas('life_group_meetings', ['life_group_id' => $group->id, 'topic' => 'John 15', 'recorded_by' => $leader->id]);
        $this->assertDatabaseHas('life_group_attendances', ['user_id' => $leader->id, 'status' => 'present']);
        $this->assertDatabaseHas('life_group_attendances', ['user_id' => $ann->id, 'status' => 'excused']);
        $this->assertDatabaseHas('life_group_attendances', ['user_id' => $ben->id, 'status' => 'absent']);

        $this->post(route('life-groups.meetings.store', $group), ['held_on' => now()->toDateString()])->assertSessionHasErrors('held_on');
        $this->get(route('life-groups.meetings.index', $group))->assertSee('1 of 3 present');
    }

    public function test_only_the_leader_can_record_meetings(): void
    {
        $group = LifeGroup::create(['name' => 'Abide', 'member_limit' => 12, 'is_active' => true, 'leader_user_id' => $this->youth()->id]);
        $member = $this->youth();
        LifeGroupMember::create(['life_group_id' => $group->id, 'user_id' => $member->id, 'status' => 'active']);

        $this->actingAs($member)->get(route('life-groups.meetings.index', $group))->assertForbidden();
        $this->post(route('life-groups.meetings.store', $group), ['held_on' => now()->toDateString()])->assertForbidden();
    }

    public function test_teens_can_only_join_groups_with_an_adult_leader(): void
    {
        $teen = $this->youth('teen');
        $noLeader = LifeGroup::create(['name' => 'No leader', 'member_limit' => 12, 'is_active' => true]);
        $teenLed = LifeGroup::create(['name' => 'Teen led', 'member_limit' => 12, 'is_active' => true, 'leader_user_id' => $this->youth('teen')->id]);
        $adultLed = LifeGroup::create(['name' => 'Adult led', 'member_limit' => 12, 'is_active' => true, 'leader_user_id' => $this->youth()->id]);

        $this->actingAs($teen)->post(route('youth.life-groups.join', $noLeader))->assertSessionHasErrors('life_group');
        $this->post(route('youth.life-groups.join', $teenLed))->assertSessionHasErrors('life_group');
        $this->post(route('youth.life-groups.join', $adultLed))->assertSessionHasNoErrors();

        $this->actingAs($teen, 'sanctum')->postJson("/api/v1/life-groups/{$noLeader->id}/join")->assertStatus(422);
        $this->assertDatabaseHas('life_group_members', ['user_id' => $teen->id, 'life_group_id' => $adultLed->id]);
        $this->assertDatabaseMissing('life_group_members', ['user_id' => $teen->id, 'life_group_id' => $noLeader->id]);
    }
}
