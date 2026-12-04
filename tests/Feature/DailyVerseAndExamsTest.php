<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\DailyVerse;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Engagement\DailyVerseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class DailyVerseAndExamsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_turns_on_the_verse_in_a_chosen_translation_and_places(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.daily-verse.index'))->assertOk()->assertSee('King James');

        $this->actingAs($admin)->put(route('admin.daily-verse.settings'), ['enabled' => '1', 'translation' => 'NIV', 'places' => ['website', 'app']])
            ->assertRedirect(route('admin.daily-verse.index'));
        $settings = app(DailyVerseService::class)->settings();
        $this->assertTrue($settings['enabled']);
        $this->assertSame('NIV', $settings['translation']);
        $this->assertSame(['website', 'app'], $settings['places']);

        // NIV has no verses yet, so the built-in list fills in.
        $this->assertSame(DailyVerse::BUILT_IN, app(DailyVerseService::class)->forPlace('website')['translation']);
        $this->assertNull(app(DailyVerseService::class)->forPlace('portal'));
    }

    public function test_copyright_translations_need_typed_text_and_public_domain_ones_are_fetched(): void
    {
        $admin = $this->admin();
        Http::fake(['bible-api.com/*' => Http::response(['text' => "For God so loved\nthe world"])]);

        $this->actingAs($admin)->post(route('admin.daily-verse.store'), ['translation' => 'NIV', 'reference' => 'John 3:16'])->assertSessionHasErrors('text');
        $this->actingAs($admin)->post(route('admin.daily-verse.store'), ['translation' => 'NIV', 'reference' => 'John 3:16', 'text' => 'For God so loved the world…'])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('admin.daily-verse.store'), ['translation' => 'KJV', 'reference' => "John 3:16\nPsalm 23:1"])->assertSessionHasNoErrors();
        $this->assertSame(2, DailyVerse::query()->where('translation', 'KJV')->count());
        $this->assertSame('For God so loved the world', DailyVerse::query()->where('translation', 'KJV')->value('text'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'translation=kjv'));
    }

    public function test_scheduled_verse_shows_on_its_day_on_the_website_and_in_the_app(): void
    {
        app(DailyVerseService::class)->saveSettings(true, 'KJV', ['website', 'app', 'portal']);
        DailyVerse::create(['reference' => 'Psalm 119:105', 'translation' => 'KJV', 'text' => 'Thy word is a lamp unto my feet', 'show_on' => now()->toDateString(), 'is_active' => true]);
        DailyVerse::create(['reference' => 'Genesis 1:1', 'translation' => 'KJV', 'text' => 'In the beginning', 'is_active' => true]);

        $this->get('/')->assertOk()->assertSee('Thy word is a lamp unto my feet')->assertSee('Psalm 119:105');
        $this->getJson('/api/v1/daily-verse')->assertOk()->assertJson(['enabled' => true, 'verse' => ['ref' => 'Psalm 119:105', 'translation_code' => 'KJV']]);

        app(DailyVerseService::class)->saveSettings(false, 'KJV', ['website', 'app']);
        $this->get('/')->assertOk()->assertDontSee('Thy word is a lamp unto my feet');
        $this->getJson('/api/v1/daily-verse')->assertOk()->assertJson(['enabled' => false, 'verse' => null]);
    }

    public function test_admin_quiz_type_keeps_exams_course_wide_and_timed(): void
    {
        $course = $this->course();
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);

        $this->actingAs($this->admin())->post(route('admin.courses.quizzes.store', $course), [
            'title' => 'Final exam', 'pass_mark' => 70, 'kind' => 'exam', 'lesson_id' => $lesson->id, 'time_limit_minutes' => 60, 'is_published' => '1',
        ])->assertSessionHasNoErrors();
        $exam = CourseQuiz::query()->where('title', 'Final exam')->firstOrFail();
        $this->assertTrue($exam->isExam());
        $this->assertNull($exam->lesson_id);
        $this->assertSame(60, $exam->time_limit_minutes);

        $this->actingAs($this->admin())->post(route('admin.courses.quizzes.store', $course), [
            'title' => 'Lesson check', 'pass_mark' => 70, 'kind' => 'quiz', 'lesson_id' => $lesson->id, 'time_limit_minutes' => 30,
        ])->assertSessionHasNoErrors();
        $quiz = CourseQuiz::query()->where('title', 'Lesson check')->firstOrFail();
        $this->assertFalse($quiz->isExam());
        $this->assertSame($lesson->id, $quiz->lesson_id);
        $this->assertNull($quiz->time_limit_minutes);
    }

    public function test_exam_opens_after_every_lesson_and_passing_it_earns_the_certificate(): void
    {
        $course = $this->course(['pass_mark' => 70]);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);
        $exam = $this->exam($course);
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);

        $this->actingAs($youth)->get(route('youth.courses.quiz', [$course, $exam]))->assertOk()->assertSee('opens once you have completed every lesson');
        $this->actingAs($youth)->post(route('youth.courses.quiz.submit', [$course, $exam]), ['answers' => [$exam->questions[0]->id => 'Jesus']])->assertSessionHas('error');
        $this->assertSame(0, QuizAttempt::query()->count());
        Sanctum::actingAs($youth);
        $this->getJson('/api/v1/quizzes/'.$exam->id)->assertStatus(403)->assertJson(['locked' => true]);

        $this->actingAs($youth)->post(route('youth.lessons.complete', $lesson))->assertSessionHas('success', fn ($m) => str_contains($m, 'final exam'));
        $this->assertFalse(CourseCertificate::query()->where('user_id', $youth->id)->exists());

        $this->actingAs($youth)->get(route('youth.courses.show', $course))->assertOk()->assertSee('Take the exam');
        $this->actingAs($youth)->get(route('youth.courses.quiz', [$course, $exam]))->assertOk()->assertSee('Submit exam')->assertSee('data-exam-timer', false);

        $this->actingAs($youth)->post(route('youth.courses.quiz.submit', [$course, $exam]), ['answers' => [$exam->questions[0]->id => 'Jesus', $exam->questions[1]->id => 'true']])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'certificate'));
        $this->assertTrue(CourseCertificate::query()->where('user_id', $youth->id)->exists());
    }

    public function test_exam_handed_in_after_the_time_limit_scores_zero(): void
    {
        $course = $this->course();
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);
        $exam = $this->exam($course);
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        $this->actingAs($youth)->post(route('youth.lessons.complete', $lesson));

        Sanctum::actingAs($youth);
        $this->getJson('/api/v1/quizzes/'.$exam->id)->assertOk()->assertJson(['kind' => 'exam', 'time_limit_minutes' => 30, 'can_submit' => true])
            ->assertJsonPath('seconds_left', fn ($s) => $s > 1700 && $s <= 1800);

        $this->travel(40)->minutes();
        $this->postJson('/api/v1/quizzes/'.$exam->id.'/submit', ['answers' => [$exam->questions[0]->id => 'Jesus', $exam->questions[1]->id => 'true']])
            ->assertCreated()->assertJsonPath('attempt.percentage', 0);
        $this->assertFalse(CourseCertificate::query()->where('user_id', $youth->id)->exists());
    }

    public function test_courses_overview_shows_certificate_statistics(): void
    {
        $course = $this->course(['title' => 'Prayer Basics']);
        foreach (range(1, 4) as $i) {
            $youth = User::factory()->create();
            CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
            if ($i === 1) {
                CourseCertificate::create(['uuid' => (string) Str::uuid(), 'course_id' => $course->id, 'user_id' => $youth->id, 'certificate_number' => 'COU-T1', 'issued_at' => now()]);
            }
        }

        $this->actingAs($this->admin())->get(route('admin.courses.index'))->assertOk()
            ->assertSee('Certificates issued')
            ->assertSee('Certificates by course')
            ->assertSee('Completion rate')
            ->assertSee('25%')
            ->assertSee('25% of 4 enrolled');
    }

    private function course(array $attributes = []): Course
    {
        return Course::create(['title' => 'Foundations '.uniqid(), 'age_category' => 'all', 'is_published' => true, ...$attributes]);
    }

    private function exam(Course $course): CourseQuiz
    {
        $exam = CourseQuiz::create(['course_id' => $course->id, 'title' => 'Final exam', 'kind' => 'exam', 'time_limit_minutes' => 30, 'pass_mark' => 70, 'is_published' => true]);
        $exam->questions()->create(['question' => 'Who is the Son of God?', 'type' => 'single_choice', 'options' => ['Jesus', 'Moses'], 'correct_answer' => ['Jesus'], 'points' => 1, 'position' => 1]);
        $exam->questions()->create(['question' => 'Paul wrote Romans.', 'type' => 'true_false', 'options' => null, 'correct_answer' => ['true'], 'points' => 1, 'position' => 2]);

        return $exam->load('questions');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }
}
