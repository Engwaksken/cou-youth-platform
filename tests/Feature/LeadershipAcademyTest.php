<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AcademyCertification;
use App\Models\AcademyTrack;
use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\GuardianConsent;
use App\Models\Mentorship;
use App\Models\OrganisationUnit;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadershipAcademyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'super_admin', ?int $unitId = null): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    /** @return array{AcademyTrack, Course, CourseQuiz} */
    private function track(array $overrides = []): array
    {
        $course = Course::query()->create(['title' => 'Servant Leadership 101', 'is_published' => true]);
        $quiz = CourseQuiz::query()->create(['course_id' => $course->id, 'title' => 'Final quiz', 'pass_mark' => 70, 'max_attempts' => 3, 'is_published' => true]);
        $track = AcademyTrack::query()->create(array_merge(['title' => 'Foundations of Leadership', 'level' => 'foundation', 'is_published' => true], $overrides));
        $track->courses()->attach($course->id, ['position' => 1]);

        return [$track, $course, $quiz];
    }

    private function completeCourse(User $user, Course $course, ?CourseQuiz $quiz = null): void
    {
        CourseEnrolment::query()->create(['course_id' => $course->id, 'user_id' => $user->id, 'progress_percent' => 100, 'completed_at' => now()]);
        if ($quiz) {
            QuizAttempt::query()->create(['course_quiz_id' => $quiz->id, 'user_id' => $user->id, 'score' => 9, 'percentage' => 90, 'passed' => true, 'answers' => [], 'submitted_at' => now()]);
        }
    }

    // Youth tracks and certification

    public function test_youth_sees_published_tracks_with_progress(): void
    {
        [, $course] = $this->track();
        AcademyTrack::query()->create(['title' => 'Draft Track', 'level' => 'advanced', 'is_published' => false]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('youth.academy'))
            ->assertOk()
            ->assertSee('Foundations of Leadership')
            ->assertSee($course->title)
            ->assertSee('0/1')
            ->assertDontSee('Draft Track')
            ->assertDontSee('Request my certificate');
    }

    public function test_completed_course_without_passed_quiz_does_not_count(): void
    {
        [$track, $course] = $this->track();
        $user = User::factory()->create();
        $this->completeCourse($user, $course);

        $this->actingAs($user)->post(route('youth.academy.certify', $track))->assertSessionHasErrors('certification');
        $this->assertDatabaseCount('academy_certifications', 0);
    }

    public function test_youth_who_finishes_a_track_can_request_and_receive_sign_off(): void
    {
        [$track, $course, $quiz] = $this->track();
        $user = User::factory()->create();
        $this->completeCourse($user, $course, $quiz);

        $this->actingAs($user)->get(route('youth.academy'))->assertSee('Request my certificate');
        $this->actingAs($user)->post(route('youth.academy.certify', $track))->assertSessionHasNoErrors();

        $cert = AcademyCertification::query()->firstOrFail();
        $this->assertSame('awaiting_signoff', $cert->status);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.academy.index'))->assertOk()->assertSee($user->name);
        $this->actingAs($admin)->put(route('admin.academy.certifications.review', $cert), ['decision' => 'certify'])->assertSessionHasNoErrors();

        $cert->refresh();
        $this->assertSame('certified', $cert->status);
        $this->assertNotNull($cert->certificate_number);
        $this->actingAs($user)->get(route('youth.academy'))->assertSee($cert->certificate_number);
    }

    public function test_sign_off_rechecks_progress(): void
    {
        [$track] = $this->track();
        $user = User::factory()->create();
        $cert = AcademyCertification::query()->create(['academy_track_id' => $track->id, 'user_id' => $user->id, 'status' => 'awaiting_signoff', 'requested_at' => now()]);

        $this->actingAs($this->admin())->put(route('admin.academy.certifications.review', $cert), ['decision' => 'certify'])
            ->assertSessionHasErrors('certification');
        $this->assertSame('awaiting_signoff', $cert->fresh()->status);
    }

    public function test_admin_can_create_a_track_with_ordered_courses(): void
    {
        $a = Course::query()->create(['title' => 'Course A', 'is_published' => true]);
        $b = Course::query()->create(['title' => 'Course B', 'is_published' => true]);

        $this->actingAs($this->admin())->post(route('admin.academy.tracks.store'), [
            'title' => 'Youth Leaders Track', 'level' => 'intermediate', 'is_published' => '1', 'course_ids' => [$b->id, $a->id],
        ])->assertRedirect(route('admin.academy.index'));

        $track = AcademyTrack::query()->where('title', 'Youth Leaders Track')->firstOrFail();
        $this->assertSame([$b->id, $a->id], $track->courses->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    // Mentorship

    public function test_admin_pairs_a_mentor_and_mentor_logs_checkins_visible_to_both(): void
    {
        $mentor = User::factory()->create(['email' => 'mentor@example.org', 'name' => 'Grace Mentor']);
        $mentee = User::factory()->create(['email' => 'mentee@example.org', 'name' => 'Daniel Mentee']);

        $this->actingAs($this->admin())->post(route('admin.academy.mentorships.store'), [
            'mentor' => 'mentor@example.org', 'mentee' => 'mentee@example.org', 'goals' => 'Lead a Bible study',
        ])->assertSessionHasNoErrors();

        $mentorship = Mentorship::query()->firstOrFail();

        $this->actingAs($mentor)->post(route('youth.mentoring.checkins.store', $mentorship), [
            'met_on' => now()->toDateString(), 'mode' => 'in_person', 'notes' => 'Planned the first session',
        ])->assertSessionHasNoErrors();

        $this->actingAs($mentee)->get(route('youth.mentoring'))
            ->assertOk()
            ->assertSee('Grace Mentor')
            ->assertSee('Lead a Bible study')
            ->assertSee('Planned the first session')
            ->assertDontSee('Log a check-in');

        $this->actingAs($mentor)->get(route('youth.mentoring'))->assertOk()->assertSee('Daniel Mentee')->assertSee('Log a check-in');
    }

    public function test_pair_mentor_form_lists_mentors_and_youth_from_the_database(): void
    {
        $adult = User::factory()->create(['name' => 'Ruth Adult']);
        YouthProfile::create(['user_id' => $adult->id, 'date_of_birth' => now()->subYears(25), 'age_category' => 'young_adult', 'interests' => []]);
        $teen = User::factory()->create(['name' => 'Tom Teen']);
        YouthProfile::create(['user_id' => $teen->id, 'date_of_birth' => now()->subYears(15), 'age_category' => 'teen', 'interests' => []]);
        $leader = $this->admin('events_manager');
        $leader->forceFill(['name' => 'Lydia Leader'])->save();

        $html = (string) $this->actingAs($this->admin())->get(route('admin.academy.index'))->assertOk()->getContent();
        $mentorSelect = $this->selectNamed($html, 'mentor_id');
        $menteeSelect = $this->selectNamed($html, 'mentee_id');

        $this->assertStringContainsString('Ruth Adult', $mentorSelect);
        $this->assertStringContainsString('Lydia Leader', $mentorSelect);
        $this->assertStringNotContainsString('Tom Teen', $mentorSelect, 'Teens are never offered as mentors.');
        $this->assertStringContainsString('Ruth Adult', $menteeSelect);
        $this->assertStringContainsString('Tom Teen', $menteeSelect);
        $this->assertStringNotContainsString('Lydia Leader', $menteeSelect, 'Mentees are youth members.');
    }

    public function test_admin_pairs_people_chosen_from_the_lists(): void
    {
        $mentor = User::factory()->create();
        $mentee = User::factory()->create();

        $this->actingAs($this->admin())->post(route('admin.academy.mentorships.store'), [
            'mentor_id' => $mentor->id, 'mentee_id' => $mentee->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('mentorships', ['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active']);

        $this->actingAs($this->admin())->post(route('admin.academy.mentorships.store'), [])
            ->assertSessionHasErrors(['mentor_id', 'mentee_id']);
    }

    public function test_scoped_admin_cannot_pair_members_outside_their_units(): void
    {
        $mine = OrganisationUnit::query()->create(['name' => 'Mine', 'type' => 'diocese']);
        $other = OrganisationUnit::query()->create(['name' => 'Other', 'type' => 'diocese']);
        $mentor = User::factory()->create();
        YouthProfile::create(['user_id' => $mentor->id, 'date_of_birth' => now()->subYears(25), 'age_category' => 'young_adult', 'organisation_unit_id' => $mine->id, 'interests' => []]);
        $outsider = User::factory()->create();
        YouthProfile::create(['user_id' => $outsider->id, 'date_of_birth' => now()->subYears(20), 'age_category' => 'young_adult', 'organisation_unit_id' => $other->id, 'interests' => []]);

        $this->actingAs($this->admin('diocesan_admin', $mine->id))->post(route('admin.academy.mentorships.store'), [
            'mentor_id' => $mentor->id, 'mentee_id' => $outsider->id, 'organisation_unit_id' => $mine->id,
        ])->assertSessionHasErrors('mentee');

        $this->assertDatabaseCount('mentorships', 0);
    }

    private function selectNamed(string $html, string $name): string
    {
        $start = strpos($html, 'name="'.$name.'"');
        $this->assertNotFalse($start, $name.' select not found.');

        return substr($html, $start, strpos($html, '</select>', $start) - $start);
    }

    public function test_mentee_cannot_log_checkins(): void
    {
        $mentor = User::factory()->create();
        $mentee = User::factory()->create();
        $mentorship = Mentorship::query()->create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active']);

        $this->actingAs($mentee)->post(route('youth.mentoring.checkins.store', $mentorship), ['met_on' => now()->toDateString(), 'mode' => 'phone'])
            ->assertForbidden();
    }

    public function test_teen_cannot_be_a_mentor_and_teen_mentee_needs_consent(): void
    {
        config(['cou_auth.require_guardian_consent' => true]);
        $teen = User::factory()->create(['email' => 'teen@example.org']);
        YouthProfile::create(['user_id' => $teen->id, 'date_of_birth' => now()->subYears(15), 'age_category' => 'teen', 'interests' => []]);
        GuardianConsent::create(['user_id' => $teen->id, 'guardian_name' => 'Parent', 'relationship' => 'Mother', 'guardian_phone' => '256701300400', 'status' => 'pending']);
        User::factory()->create(['email' => 'adult@example.org']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.academy.mentorships.store'), ['mentor' => 'teen@example.org', 'mentee' => 'adult@example.org'])
            ->assertSessionHasErrors('mentor');
        $this->actingAs($admin)->post(route('admin.academy.mentorships.store'), ['mentor' => 'adult@example.org', 'mentee' => 'teen@example.org'])
            ->assertSessionHasErrors('mentee');

        $this->assertDatabaseCount('mentorships', 0);
    }

    // Access

    public function test_scoped_admin_cannot_review_another_units_certification(): void
    {
        $mine = OrganisationUnit::query()->create(['name' => 'Mine Diocese', 'type' => 'diocese']);
        $other = OrganisationUnit::query()->create(['name' => 'Other Diocese', 'type' => 'diocese']);
        [$track] = $this->track(['organisation_unit_id' => $other->id]);
        $cert = AcademyCertification::query()->create(['academy_track_id' => $track->id, 'user_id' => User::factory()->create()->id, 'status' => 'awaiting_signoff']);

        $this->actingAs($this->admin('diocesan_admin', $mine->id))
            ->put(route('admin.academy.certifications.review', $cert), ['decision' => 'decline'])
            ->assertForbidden();
    }

    public function test_mission_coordinator_role_opens_missions_but_not_academy(): void
    {
        $unit = OrganisationUnit::query()->create(['name' => 'Parish', 'type' => 'parish']);
        $coordinator = $this->admin('mission_coordinator', $unit->id);

        $this->actingAs($coordinator)->get(route('admin.missions.index'))->assertOk();
        $this->actingAs($coordinator)->get(route('admin.academy.index'))->assertForbidden();
    }

    public function test_content_manager_can_open_the_academy(): void
    {
        $this->actingAs($this->admin('content_manager'))->get(route('admin.academy.index'))->assertOk();
    }
}
