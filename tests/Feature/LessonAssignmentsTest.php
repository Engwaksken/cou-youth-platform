<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\Lesson;
use App\Models\LessonAssignmentSubmission;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LessonAssignmentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Lesson::MEDIA_DISK);
        Storage::fake(LessonAssignmentSubmission::FILE_DISK);
    }

    public function test_lesson_form_has_notes_quiz_and_assignment_tabs(): void
    {
        $course = $this->course();
        Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);

        $this->actingAs($this->admin())->get(route('admin.courses.index'))->assertOk()
            ->assertSee('role="tabpanel" id="lesson-new-0-notes"', false)
            ->assertSee('id="lesson-new-__INDEX__-quiz"', false)
            ->assertSee('Assignment instructions')
            ->assertSee('Question 5');
    }

    public function test_admin_adds_a_lesson_with_a_quick_quiz_and_an_assignment(): void
    {
        $course = $this->course(['pass_mark' => 80]);
        $this->actingAs($this->admin())->post(route('admin.courses.lessons.store', $course), ['lessons' => [[
            'title' => 'The Good Samaritan', 'is_published' => '1', 'body' => 'Notes',
            'assignment_instructions' => 'Describe one way you will be a good neighbour.', 'assignment_submission' => 'text', 'assignment_required' => '1',
            'quiz_questions' => [
                ['question' => 'Who told the parable?', 'options' => ['Jesus', 'Paul', '', ''], 'correct' => '0'],
                ['question' => '', 'options' => ['', '', '', '']],
            ],
        ]]])->assertSessionHasNoErrors();

        $lesson = Lesson::query()->where('title', 'The Good Samaritan')->firstOrFail();
        $this->assertTrue($lesson->hasAssignment());
        $this->assertTrue($lesson->assignment_required);
        $this->assertSame('text', $lesson->assignment_submission);
        $quiz = CourseQuiz::query()->where('lesson_id', $lesson->id)->firstOrFail();
        $this->assertSame(1, $quiz->questions()->count());
        $this->assertSame(['Jesus', 'Paul'], $quiz->questions()->first()->options);
        $this->assertSame(['Jesus'], $quiz->questions()->first()->correct_answer);
        $this->assertSame(80, (int) $quiz->pass_mark);
    }

    public function test_quick_quiz_question_needs_a_right_answer(): void
    {
        $course = $this->course();
        $this->actingAs($this->admin())->post(route('admin.courses.lessons.store', $course), ['lessons' => [[
            'title' => 'One', 'quiz_questions' => [['question' => 'Who?', 'options' => ['A', 'B']]],
        ]]])->assertSessionHasErrors('lessons.0.quiz_questions');
        $this->assertSame(0, Lesson::query()->count());
    }

    public function test_required_assignment_blocks_completion_until_handed_in_then_leader_reviews(): void
    {
        $course = $this->course();
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true,
            'assignment_instructions' => 'Write a prayer.', 'assignment_submission' => 'either', 'assignment_required' => true]);
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);

        $this->actingAs($youth)->get(route('youth.courses.show', $course))->assertOk()->assertSee('Write a prayer.')->assertSee('Hand in assignment');
        $this->actingAs($youth)->post(route('youth.lessons.complete', $lesson))->assertSessionHas('error', fn ($m) => str_contains($m, 'Hand in'));
        $this->assertFalse(DB::table('lesson_progress')->where('user_id', $youth->id)->whereNotNull('completed_at')->exists());

        $this->actingAs($youth)->post(route('youth.lessons.assignment', [$course, $lesson]), [])->assertSessionHasErrors('body');
        $this->actingAs($youth)->post(route('youth.lessons.assignment', [$course, $lesson]), ['file' => UploadedFile::fake()->create('prayer.pdf', 30, 'application/pdf')])
            ->assertSessionHas('success');
        $submission = LessonAssignmentSubmission::query()->firstOrFail();
        Storage::disk(LessonAssignmentSubmission::FILE_DISK)->assertExists($submission->file_path);

        $this->actingAs($youth)->post(route('youth.lessons.complete', $lesson))->assertSessionHas('success');

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.courses.assignments.index', $course))->assertOk()->assertSee('prayer.pdf')->assertSee('Waiting for review');
        $this->actingAs($admin)->get(route('admin.courses.assignments.file', [$course, $submission]))->assertOk();
        $this->actingAs($admin)->put(route('admin.courses.assignments.review', [$course, $submission]), ['status' => 'needs_changes'])->assertSessionHasErrors('feedback');
        $this->actingAs($admin)->put(route('admin.courses.assignments.review', [$course, $submission]), ['status' => 'needs_changes', 'feedback' => 'Add a Bible verse.'])
            ->assertSessionHas('success');
        $this->assertSame('needs_changes', $submission->fresh()->status);
        $this->assertDatabaseHas('platform_notifications', ['title' => 'Your assignment needs changes']);

        $this->actingAs($youth)->get(route('youth.courses.show', $course))->assertSee('Add a Bible verse.')->assertSee('Hand in again');
        $this->actingAs($youth)->post(route('youth.lessons.assignment', [$course, $lesson]), ['body' => 'Lord, help me. Psalm 23:1'])->assertSessionHas('success');
        $this->assertSame('submitted', $submission->fresh()->status);

        $this->actingAs($admin)->put(route('admin.courses.assignments.review', [$course, $submission]), ['status' => 'approved'])->assertSessionHas('success');
        $this->actingAs($youth)->post(route('youth.lessons.assignment', [$course, $lesson]), ['body' => 'Changed'])->assertSessionHas('error');
    }

    public function test_app_gets_the_assignment_and_hands_it_in(): void
    {
        $course = $this->course();
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true,
            'assignment_instructions' => 'Share a testimony.', 'assignment_submission' => 'text', 'assignment_required' => true]);
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        Sanctum::actingAs($youth);

        $this->getJson('/api/v1/courses/'.$course->id)->assertOk()
            ->assertJsonPath('lessons.0.assignment.instructions', 'Share a testimony.')
            ->assertJsonPath('lessons.0.assignment.required', true)
            ->assertJsonPath('lessons.0.assignment.submission', null);
        $this->postJson('/api/v1/lessons/'.$lesson->id.'/complete')->assertStatus(422)->assertJson(['assignment_required' => true]);
        $this->postJson('/api/v1/lessons/'.$lesson->id.'/assignment', ['body' => 'God provided school fees.'])->assertCreated()->assertJsonPath('submission.status', 'submitted');
        $this->postJson('/api/v1/lessons/'.$lesson->id.'/complete')->assertOk();
        $this->getJson('/api/v1/courses/'.$course->id)->assertJsonPath('lessons.0.assignment.submission.body', 'God provided school fees.');
    }

    public function test_other_youth_cannot_download_a_submission(): void
    {
        $course = $this->course();
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true, 'assignment_instructions' => 'Upload.', 'assignment_submission' => 'file']);
        $owner = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $owner->id]);
        $this->actingAs($owner)->post(route('youth.lessons.assignment', [$course, $lesson]), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHas('success');

        $this->actingAs($owner)->get(route('youth.lessons.assignment.file', [$course, $lesson]))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('youth.lessons.assignment.file', [$course, $lesson]))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('admin.courses.assignments.index', $course))->assertForbidden();
    }

    private function course(array $attributes = []): Course
    {
        return Course::create(['title' => 'Foundations '.uniqid(), 'age_category' => 'all', 'is_published' => true, ...$attributes]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }
}
