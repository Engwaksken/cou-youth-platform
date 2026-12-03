<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\Lesson;
use App\Models\OrganisationUnit;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Progress\MemberProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class YouthProgressTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function youth(string $name, ?OrganisationUnit $church = null, ?OrganisationUnit $diocese = null, array $profile = []): User
    {
        $user = User::factory()->create(['name' => $name]);
        YouthProfile::query()->create(array_merge([
            'user_id' => $user->id,
            'date_of_birth' => now()->subYears(20)->toDateString(),
            'age_category' => 'youth',
            'organisation_unit_id' => $church?->id,
            'diocese_id' => $diocese?->id,
        ], $profile));

        return $user;
    }

    private function admin(string $role = 'super_admin', ?int $unitId = null): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    /** A course with two lessons and a quiz; the user has done one lesson and failed the quiz once. */
    private function halfDoneCourse(User $user, string $title = 'Faith Foundations'): Course
    {
        $course = Course::query()->create(['title' => $title, 'is_published' => true]);
        $first = Lesson::query()->create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);
        Lesson::query()->create(['course_id' => $course->id, 'title' => 'Two', 'position' => 2, 'is_published' => true]);
        Lesson::query()->create(['course_id' => $course->id, 'title' => 'Draft', 'position' => 3, 'is_published' => false]);
        DB::table('lesson_progress')->insert(['lesson_id' => $first->id, 'user_id' => $user->id, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        CourseEnrolment::query()->create(['course_id' => $course->id, 'user_id' => $user->id, 'progress_percent' => 50]);
        $quiz = CourseQuiz::query()->create(['course_id' => $course->id, 'title' => 'Quiz', 'pass_mark' => 70, 'is_published' => true]);
        QuizAttempt::query()->create(['course_quiz_id' => $quiz->id, 'user_id' => $user->id, 'score' => 4, 'percentage' => 40, 'passed' => false, 'answers' => [], 'submitted_at' => now()]);

        return $course;
    }

    public function test_course_report_counts_published_lessons_quizzes_and_certificates(): void
    {
        $user = $this->youth('Grace Akello');
        $course = $this->halfDoneCourse($user);
        $done = Course::query()->create(['title' => 'Prayer Basics', 'is_published' => true]);
        CourseEnrolment::query()->create(['course_id' => $done->id, 'user_id' => $user->id, 'progress_percent' => 100, 'completed_at' => now()]);
        CourseCertificate::query()->create(['uuid' => (string) Str::uuid(), 'course_id' => $done->id, 'user_id' => $user->id, 'certificate_number' => 'COU-1', 'issued_at' => now()]);

        $report = app(MemberProgress::class)->report($user);
        $row = $report['courses']->firstWhere('course.id', $course->id);

        $this->assertSame('in_progress', $row['status']);
        $this->assertSame(1, $row['lessons_done']);
        $this->assertSame(2, $row['lessons_total']);
        $this->assertSame(0, $row['quizzes_passed']);
        $this->assertSame(1, $row['quizzes_total']);
        $this->assertSame(40, $row['best_score']);
        $this->assertSame(['enrolled' => 2, 'in_progress' => 1, 'completed' => 1, 'average' => 75], array_intersect_key($report['totals'], array_flip(['enrolled', 'in_progress', 'completed', 'average'])));
        $this->assertSame(1, $report['totals']['certificates']);
    }

    public function test_profile_checklist_reports_what_is_missing(): void
    {
        $church = OrganisationUnit::query()->create(['name' => 'St Paul', 'type' => 'local_church']);
        $user = $this->youth('Grace', $church, null, ['school_institution' => 'Makerere', 'interests' => ['Music']]);

        $profile = app(MemberProgress::class)->profile($user);

        $this->assertSame(['Profile photo', 'Diocese'], $profile['missing']);
        $this->assertSame(71, $profile['percent']);
    }

    public function test_youth_sees_their_own_progress_page_and_menu_link(): void
    {
        $user = $this->youth('Grace Akello');
        $this->halfDoneCourse($user);

        $this->actingAs($user)->get(route('youth.progress'))
            ->assertOk()
            ->assertSee('Faith Foundations')
            ->assertSee('1/2')
            ->assertSee('best 40%')
            ->assertSee('Finish your profile')
            ->assertSee('<span class="label">My Progress</span>', false);
    }

    public function test_dashboard_and_profile_show_the_same_completeness(): void
    {
        $user = $this->youth('Grace Akello');
        $percent = app(MemberProgress::class)->profile($user)['percent'];

        $this->actingAs($user)->get(route('youth.dashboard'))->assertOk()->assertSee("Your profile is {$percent}% done");
        $this->actingAs($user)->get(route('youth.profile'))->assertOk()->assertSee("<strong>{$percent}%</strong> complete", false);
    }

    public function test_super_admin_lists_youth_with_progress_and_filters_by_learning(): void
    {
        $started = $this->youth('Grace Started');
        $this->halfDoneCourse($started);
        $this->youth('Peter Idle');
        User::factory()->create(['name' => 'Not A Youth']);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.youth-progress.index'))
            ->assertOk()
            ->assertSee('Grace Started')
            ->assertSee('Peter Idle')
            ->assertDontSee('Not A Youth');

        $this->actingAs($admin)->get(route('admin.youth-progress.index', ['learning' => 'none']))
            ->assertOk()->assertSee('Peter Idle')->assertDontSee('Grace Started');

        $this->actingAs($admin)->get(route('admin.youth-progress.index', ['learning' => 'in_progress']))
            ->assertOk()->assertSee('Grace Started')->assertDontSee('Peter Idle');

        $this->actingAs($admin)->get(route('admin.youth-progress.show', $started))
            ->assertOk()->assertSee('Faith Foundations')->assertSee('1/2')->assertSee('Profile checklist')
            // Four tabs, the checklist open first.
            ->assertSeeInOrder(['data-tab-target="yp-profile"', 'data-tab-target="yp-involvement"', 'data-tab-target="yp-courses"', 'data-tab-target="yp-academy"'], false)
            ->assertSee('id="yp-profile" class="tab-panel active"', false)
            ->assertSee('id="yp-courses" class="tab-panel"', false);
    }

    public function test_diocesan_admin_only_sees_youth_in_their_units(): void
    {
        $mine = OrganisationUnit::query()->create(['name' => 'Mine Diocese', 'type' => 'diocese']);
        $parish = OrganisationUnit::query()->create(['name' => 'Mine Parish', 'type' => 'local_church', 'parent_id' => $mine->id]);
        $other = OrganisationUnit::query()->create(['name' => 'Other Diocese', 'type' => 'diocese']);

        $inParish = $this->youth('Parish Youth', $parish);
        $this->youth('Diocese Only Youth', null, $mine);
        $outside = $this->youth('Outside Youth', null, $other);

        $admin = $this->admin('diocesan_admin', $mine->id);

        $this->actingAs($admin)->get(route('admin.youth-progress.index'))
            ->assertOk()
            ->assertSee('Parish Youth')
            ->assertSee('Diocese Only Youth')
            ->assertDontSee('Outside Youth');

        $this->actingAs($admin)->get(route('admin.youth-progress.show', $inParish))->assertOk();
        $this->actingAs($admin)->get(route('admin.youth-progress.show', $outside))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.youth-progress.index', ['diocese_id' => $other->id]))->assertForbidden();
    }

    public function test_roles_without_youth_oversight_cannot_open_progress(): void
    {
        $unit = OrganisationUnit::query()->create(['name' => 'Parish', 'type' => 'parish']);

        $this->actingAs($this->admin('mission_coordinator', $unit->id))->get(route('admin.youth-progress.index'))->assertForbidden();
        $this->actingAs($this->youth('Plain Youth'))->get(route('admin.youth-progress.index'))->assertForbidden();
    }

    public function test_csv_export_lists_progress_and_neutralises_formulas(): void
    {
        $user = $this->youth('=HYPERLINK("x")');
        $this->halfDoneCourse($user);

        $response = $this->actingAs($this->admin())->get(route('admin.youth-progress.export.csv'))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Name,"Local church",Diocese,"Age group","Profile %"', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString(',1,0,50,1,0,', $csv);
    }
}
