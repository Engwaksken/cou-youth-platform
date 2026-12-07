<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseDepartment;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\Lesson;
use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CourseDepartmentsAndTutorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adds_edits_and_deletes_departments(): void
    {
        $admin = $this->staff('super_admin');

        $this->actingAs($admin)->post(route('admin.course-departments.store'), ['name' => 'Leadership', 'description' => 'Leading well', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $department = CourseDepartment::query()->sole();
        $this->assertTrue($department->is_active);

        $this->actingAs($admin)->post(route('admin.course-departments.store'), ['name' => 'Leadership'])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)->put(route('admin.course-departments.update', $department), ['name' => 'Servant Leadership', 'sort_order' => 2])
            ->assertSessionHasNoErrors();
        $department->refresh();
        $this->assertSame('Servant Leadership', $department->name);
        $this->assertFalse($department->is_active);

        $course = $this->course(['course_department_id' => $department->id]);
        $this->actingAs($admin)->delete(route('admin.course-departments.destroy', $department))->assertSessionHasNoErrors();
        $this->assertNull($course->fresh()->course_department_id);
        $this->assertTrue(Course::query()->whereKey($course->id)->exists());
    }

    public function test_departments_have_their_own_page_under_user_and_access(): void
    {
        $admin = $this->staff('super_admin');
        CourseDepartment::query()->create(['name' => 'Life Skills', 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.course-departments.index'))->assertOk()
            ->assertSee('Course Departments')->assertSee('Life Skills')
            ->assertSee('href="'.route('admin.course-departments.index').'"', false);

        // Saving from this page comes back to it; from the Courses tab, back to the tab.
        $this->actingAs($admin)->from(route('admin.course-departments.index'))
            ->post(route('admin.course-departments.store'), ['name' => 'Worship', 'is_active' => '1'])
            ->assertRedirect(route('admin.course-departments.index'));
        $this->actingAs($admin)->from(route('admin.courses.index'))
            ->post(route('admin.course-departments.store'), ['name' => 'Missions', 'is_active' => '1'])
            ->assertRedirect(route('admin.courses.index').'#courses-departments');

        $this->actingAs($this->staff('tutor'))->get(route('admin.course-departments.index'))->assertForbidden();
    }

    public function test_hidden_departments_are_listed_with_their_courses(): void
    {
        $admin = $this->staff('super_admin');
        $hidden = CourseDepartment::query()->create(['name' => 'Old Programmes', 'is_active' => false]);
        CourseDepartment::query()->create(['name' => 'Worship', 'is_active' => true]);
        $this->course(['title' => 'Retired leadership course', 'course_department_id' => $hidden->id, 'is_published' => false]);

        $this->actingAs($admin)->get(route('admin.course-departments.index', ['status' => 'hidden']))->assertOk()
            ->assertSee('Old Programmes')->assertDontSee('<strong>Worship</strong>', false)
            ->assertSee('Retired leadership course')->assertSee('Draft');
        $this->actingAs($admin)->get(route('admin.course-departments.index', ['status' => 'active']))->assertOk()
            ->assertSee('<strong>Worship</strong>', false)->assertDontSee('Old Programmes');
    }

    public function test_hierarchy_admins_and_tutors_cannot_manage_departments(): void
    {
        $unit = OrganisationUnit::query()->create(['type' => 'diocese', 'name' => 'Diocese A', 'is_active' => true]);

        $this->actingAs($this->staff('diocesan_admin', $unit->id))->post(route('admin.course-departments.store'), ['name' => 'Bible Study'])->assertForbidden();
        $this->actingAs($this->staff('tutor'))->post(route('admin.course-departments.store'), ['name' => 'Bible Study'])->assertForbidden();
        $this->assertFalse(CourseDepartment::query()->exists());
    }

    public function test_admin_sets_department_and_tutors_on_a_course(): void
    {
        $admin = $this->staff('super_admin');
        $department = CourseDepartment::query()->create(['name' => 'Leadership', 'is_active' => true]);
        $tutor = $this->staff('tutor');
        $notTutor = User::factory()->create();
        $base = ['title' => 'Leading well', 'age_category' => 'all', 'visual_type' => 'icon', 'icon_class' => 'fa-book', 'pass_mark' => 70];

        $this->actingAs($admin)->post(route('admin.courses.store'), [...$base, 'course_department_id' => $department->id, 'sync_tutors' => '1', 'tutor_ids' => [$notTutor->id]])
            ->assertSessionHasErrors('tutor_ids.0');

        $this->actingAs($admin)->post(route('admin.courses.store'), [...$base, 'course_department_id' => $department->id, 'sync_tutors' => '1', 'tutor_ids' => [$tutor->id]])
            ->assertSessionHasNoErrors();
        $course = Course::query()->sole();
        $this->assertSame($department->id, (int) $course->course_department_id);
        $this->assertSame([$tutor->id], $course->tutors()->pluck('users.id')->map(fn ($id) => (int) $id)->all());

        // Saving the form with no tutor ticked removes them.
        $this->actingAs($admin)->put(route('admin.courses.update', $course), [...$base, 'sync_tutors' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, $course->tutors()->count());

        $this->actingAs($admin)->get(route('admin.courses.index'))->assertOk()
            ->assertSee('Departments')->assertSee($tutor->name);
    }

    public function test_tutor_sees_and_teaches_only_assigned_courses(): void
    {
        $tutor = $this->staff('tutor');
        $mine = $this->course(['title' => 'Mine to teach']);
        $other = $this->course(['title' => 'Someone else course']);
        $mine->tutors()->attach($tutor->id);

        $this->actingAs($tutor)->get(route('admin.dashboard'))->assertRedirect(route('admin.courses.index'));
        $this->actingAs($tutor)->get(route('admin.courses.index'))->assertOk()
            ->assertSee('Mine to teach')->assertDontSee('Someone else course')
            ->assertDontSee('data-open-modal="course-create"', false)
            ->assertDontSee('data-open-modal="course-edit-'.$mine->id.'"', false);

        // Lessons on their course.
        $this->actingAs($tutor)->post(route('admin.courses.lessons.store', $mine), ['lessons' => [['title' => 'Week one', 'body' => 'Hello', 'is_published' => '1']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $mine->lessons()->count());
        $this->actingAs($tutor)->post(route('admin.courses.lessons.store', $other), ['lessons' => [['title' => 'Nope', 'body' => 'x']]])
            ->assertForbidden();

        // Quizzes on their course only.
        $this->actingAs($tutor)->get(route('admin.courses.quizzes.index', $mine))->assertOk();
        $this->actingAs($tutor)->post(route('admin.courses.quizzes.store', $mine), ['title' => 'Check-in', 'pass_mark' => 70])->assertSessionHasNoErrors();
        $this->actingAs($tutor)->get(route('admin.courses.quizzes.index', $other))->assertForbidden();
        $otherQuiz = CourseQuiz::create(['course_id' => $other->id, 'title' => 'Theirs', 'pass_mark' => 70, 'is_published' => true]);
        $this->actingAs($tutor)->put(route('admin.quizzes.update', $otherQuiz), ['title' => 'Taken', 'pass_mark' => 50])->assertForbidden();
        $this->actingAs($tutor)->delete(route('admin.quizzes.destroy', $otherQuiz))->assertForbidden();
        $this->assertSame('Theirs', $otherQuiz->fresh()->title);

        // Assignments and learners.
        $this->actingAs($tutor)->get(route('admin.courses.assignments.index', $mine))->assertOk();
        $this->actingAs($tutor)->get(route('admin.courses.assignments.index', $other))->assertForbidden();
        $this->actingAs($tutor)->get(route('admin.courses.learners', $other))->assertForbidden();
    }

    public function test_tutor_cannot_change_course_settings_even_in_their_unit(): void
    {
        $unit = OrganisationUnit::query()->create(['type' => 'parish', 'name' => 'St Paul', 'is_active' => true]);
        $tutor = $this->staff('tutor', $unit->id);
        $course = $this->course(['title' => 'Parish course', 'organisation_unit_id' => $unit->id]);
        $course->tutors()->attach($tutor->id);
        $base = ['title' => 'Renamed', 'age_category' => 'all', 'visual_type' => 'icon', 'icon_class' => 'fa-book', 'pass_mark' => 70, 'organisation_unit_id' => $unit->id];

        $this->actingAs($tutor)->put(route('admin.courses.update', $course), $base)->assertForbidden();
        $this->actingAs($tutor)->delete(route('admin.courses.destroy', $course))->assertForbidden();
        $this->actingAs($tutor)->post(route('admin.courses.store'), $base)->assertForbidden();
        $this->assertSame('Parish course', $course->fresh()->title);

        // A course in the unit they were not assigned to stays hidden.
        $this->course(['title' => 'Not assigned here', 'organisation_unit_id' => $unit->id]);
        $this->actingAs($tutor)->get(route('admin.courses.index'))->assertOk()->assertDontSee('Not assigned here');
    }

    public function test_quizzes_are_limited_to_the_course_admins(): void
    {
        $unitA = OrganisationUnit::query()->create(['type' => 'diocese', 'name' => 'Diocese A', 'is_active' => true]);
        $unitB = OrganisationUnit::query()->create(['type' => 'diocese', 'name' => 'Diocese B', 'is_active' => true]);
        $course = $this->course(['organisation_unit_id' => $unitB->id]);
        $quiz = CourseQuiz::create(['course_id' => $course->id, 'title' => 'Quiz', 'pass_mark' => 70, 'is_published' => true]);

        $this->actingAs($this->staff('diocesan_admin', $unitA->id))->delete(route('admin.quizzes.destroy', $quiz))->assertForbidden();
        $this->actingAs($this->staff('diocesan_admin', $unitB->id))->delete(route('admin.quizzes.destroy', $quiz))->assertSessionHasNoErrors();
        $this->assertFalse(CourseQuiz::query()->whereKey($quiz->id)->exists());
    }

    public function test_tutor_follows_their_learners(): void
    {
        $tutor = $this->staff('tutor');
        $course = $this->course(['title' => 'Mine']);
        $course->tutors()->attach($tutor->id);
        Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);
        $learner = User::factory()->create(['name' => 'Grace Learner']);
        CourseEnrolment::query()->create(['course_id' => $course->id, 'user_id' => $learner->id, 'progress_percent' => 50]);

        $this->actingAs($tutor)->get(route('admin.courses.learners', $course))->assertOk()
            ->assertSee('Grace Learner')->assertSee('50%');
    }

    public function test_learners_see_the_department_and_tutors(): void
    {
        $department = CourseDepartment::query()->create(['name' => 'Bible Study', 'is_active' => true]);
        $tutor = $this->staff('tutor');
        $tutor->update(['name' => 'Rev. Tutor']);
        $course = $this->course(['title' => 'Romans', 'course_department_id' => $department->id]);
        $course->tutors()->attach($tutor->id);
        $this->course(['title' => 'Unrelated']);

        $this->get(route('public.courses.show', $course))->assertOk()->assertSee('Bible Study')->assertSee('Rev. Tutor');
        $this->get(route('public.courses', ['department' => $department->id]))->assertOk()->assertSee('Romans')->assertDontSee('Unrelated');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/courses/'.$course->id)->assertOk()
            ->assertJsonPath('department.name', 'Bible Study')
            ->assertJsonPath('tutors.0.name', 'Rev. Tutor')
            ->assertJsonMissingPath('tutors.0.email');
        $this->getJson('/api/v1/courses?department='.$department->id)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.department.name', 'Bible Study')
            ->assertJsonPath('data.0.tutors.0.name', 'Rev. Tutor');
    }

    private function course(array $attributes = []): Course
    {
        return Course::query()->create([
            'title' => 'Course', 'is_published' => true, 'age_category' => 'all', 'visual_type' => 'icon', 'icon_class' => 'fa-book',
            ...$attributes,
        ]);
    }

    private function staff(string $role, ?int $unitId = null): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }
}
