<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LifeGroup;
use App\Models\OrganisationUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class YouthPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_youth_dashboard_requires_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_youth_can_open_dashboard_and_profile(): void
    {
        $user = User::factory()->create(['name' => 'Youth Member']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Youth Member')
            ->assertSee('<span class="scribble">Youth</span>', false)
            ->assertSee('Your profile')
            ->assertSee('day streak');

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSeeText('Youth Member')
            ->assertSeeText('Overview')
            ->assertSeeText('Profile strength')
            ->assertSeeText('Edit profile');
    }

    public function test_authenticated_youth_can_create_and_update_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/profile', [
                'diocese_id' => $this->dioceseId(),
                'date_of_birth' => '2003-04-15',
                'age_category' => 'youth',
                'school_institution' => 'Uganda Christian University',
                'interests' => 'technology, music',
                'talents' => 'leadership, singing',
                'skills' => 'coding, design',
                'ministry_interests' => 'media, worship',
                'profile_public' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('youth_profiles', [
            'user_id' => $user->id,
            'age_category' => 'youth',
            'school_institution' => 'Uganda Christian University',
            'profile_public' => true,
        ]);
    }

    public function test_profile_church_choices_are_local_churches_in_the_selected_diocese(): void
    {
        $user = User::factory()->create();
        $dioceseId = $this->dioceseId();
        $otherDiocese = OrganisationUnit::create(['type' => 'diocese', 'name' => 'Test Other Diocese', 'is_active' => true]);
        $localChurch = OrganisationUnit::create(['parent_id' => $dioceseId, 'type' => 'local_church', 'name' => 'St Mark Local Church', 'is_active' => true]);
        $otherChurch = OrganisationUnit::create(['parent_id' => $otherDiocese->id, 'type' => 'local_church', 'name' => 'St Luke Local Church', 'is_active' => true]);

        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertSee('Your local church')
            ->assertSee('"id":'.$localChurch->id.',"d":'.$dioceseId, false)
            ->assertSee('St Mark Local Church')
            ->assertSee('"id":'.$otherChurch->id.',"d":'.$otherDiocese->id, false)
            ->assertSee('St Luke Local Church')
            ->assertSee('c.d === dioceseId', false)
            ->assertSee('Other (type my church)', false);

        $this->from('/profile')->put('/profile', [
            'diocese_id' => $dioceseId,
            'organisation_unit_id' => $otherChurch->id,
            'date_of_birth' => '2003-04-15',
        ])->assertRedirect('/profile')->assertSessionHasErrors('organisation_unit_id');
    }

    public function test_youth_can_type_a_church_that_is_not_listed(): void
    {
        $user = User::factory()->create();
        $dioceseId = $this->dioceseId();

        $this->actingAs($user)->from('/profile')->put('/profile', [
            'diocese_id' => $dioceseId,
            'organisation_unit_id' => 'other',
            'date_of_birth' => '2003-04-15',
        ])->assertRedirect('/profile')->assertSessionHasErrors('other_church_name');

        $this->actingAs($user)->put('/profile', [
            'diocese_id' => $dioceseId,
            'organisation_unit_id' => 'other',
            'other_church_name' => "St Peter's Church, Kyebando",
            'date_of_birth' => '2003-04-15',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('youth_profiles', [
            'user_id' => $user->id,
            'organisation_unit_id' => null,
            'other_church_name' => "St Peter's Church, Kyebando",
        ]);
    }

    public function test_youth_can_join_and_leave_an_active_life_group(): void
    {
        $user = User::factory()->create();
        $group = LifeGroup::create([
            'name' => 'Young Disciples Fellowship',
            'description' => 'Weekly youth fellowship.',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post('/my-life-groups/'.$group->id.'/join')
            ->assertRedirect();

        $this->assertDatabaseHas('life_group_members', [
            'life_group_id' => $group->id,
            'user_id' => $user->id,
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->delete('/my-life-groups/'.$group->id.'/leave')
            ->assertRedirect();

        $this->assertDatabaseHas('life_group_members', [
            'life_group_id' => $group->id,
            'user_id' => $user->id,
            'status' => 'left',
        ]);
    }

    public function test_profile_ignores_submitted_age_category_and_derives_it_from_date_of_birth(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'diocese_id' => $this->dioceseId(),
                'date_of_birth' => '2004-01-01',
                'age_category' => 'adult',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasNoErrors();

        $profile = \App\Models\YouthProfile::query()
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->assertSame('2004-01-01', $profile->date_of_birth->toDateString());
        $this->assertSame('youth', $profile->age_category);
    }

    public function test_sidebar_groups_can_fold_and_the_current_group_always_opens(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('youth.learning'))->assertOk();

        foreach (['discipleship', 'connect', 'events', 'grow', 'serve', 'talent', 'media', 'news', 'profile'] as $group) {
            $response->assertSee('data-nav-toggle="'.$group.'" aria-expanded="true" aria-controls="nav-'.$group.'"', false)
                ->assertSee('<div class="nav-items" id="nav-'.$group.'">', false);
        }

        // The page being viewed (Courses, in "Discipleship") is never hidden by a saved fold,
        // and with nothing saved yet every other section starts folded.
        $response->assertSee("k!=='discipleship'", false)
            ->assertSee('saved===null?', false)
            ->assertSee('data-side-toggle', false);
    }
}
