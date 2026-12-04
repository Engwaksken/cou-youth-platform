<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\Lesson;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CourseLessonsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Lesson::MEDIA_DISK);
    }

    public function test_admin_adds_several_structured_lessons_with_durations_files_and_links(): void
    {
        $course = $this->course();

        $this->actingAs($this->admin())->post(route('admin.courses.lessons.store', $course), [
            'lessons' => [
                0 => ['title' => 'Who is Jesus?', 'duration_minutes' => '60', 'media_type' => 'url', 'media_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'is_published' => '1',
                    'introduction' => 'Why Jesus matters.', 'objectives' => "Know Jesus\nTrust Jesus\nFollow Jesus", 'body' => 'Main teaching',
                    'bible_references' => "John 3:16\nRomans 5:8", 'practical_activity' => 'Pair and share', 'reflection_questions' => "Who is Jesus to you?\nWhat will you change?",
                    'memory_verse' => 'John 3:16', 'closing_prayer' => 'Lord, help us.'],
                3 => ['title' => 'Prayer', 'duration_minutes' => '120', 'media_type' => 'pdf', 'media_file' => UploadedFile::fake()->create('prayer-guide.pdf', 120, 'application/pdf'), 'is_published' => '1'],
                7 => ['title' => 'Draft notes', 'body' => 'Coming later'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', '3 lessons added.');

        $lessons = $course->lessons()->get();
        $this->assertSame(['Who is Jesus?', 'Prayer', 'Draft notes'], $lessons->pluck('title')->all());
        $this->assertSame([1, 2, 3], $lessons->pluck('position')->map(fn ($p) => (int) $p)->all());

        [$link, $pdf, $draft] = $lessons->all();
        $this->assertSame('60 mins', $link->durationLabel());
        $this->assertSame('2 hours', $pdf->durationLabel());
        $this->assertNull($draft->durationLabel());
        $this->assertSame(['Know Jesus', 'Trust Jesus', 'Follow Jesus'], $link->lines('objectives'));
        $this->assertSame(['introduction', 'objectives', 'body', 'bible_references', 'practical_activity', 'reflection_questions', 'memory_verse', 'closing_prayer'], array_column($link->filledSections(), 'key'));
        $this->assertSame('url', $link->media_type);
        $this->assertSame('prayer-guide.pdf', $pdf->media_name);
        Storage::disk(Lesson::MEDIA_DISK)->assertExists($pdf->media_path);
        $this->assertFalse($draft->is_published);
    }

    public function test_lesson_rows_are_validated_per_media_type_and_duration(): void
    {
        $course = $this->course();

        $this->actingAs($this->admin())->post(route('admin.courses.lessons.store', $course), [
            'lessons' => [
                ['title' => 'Video', 'media_type' => 'video', 'media_file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
                ['title' => 'Link', 'media_type' => 'url'],
                ['title' => 'Odd length', 'duration_minutes' => '50'],
                ['title' => 'No file', 'media_type' => 'audio'],
            ],
        ])->assertSessionHasErrors(['lessons.0.media_file', 'lessons.1.media_url', 'lessons.2.duration_minutes', 'lessons.3.media_file']);

        $this->assertSame(0, $course->lessons()->count());
    }

    public function test_admin_sets_course_dates_and_pass_mark(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.courses.store'), [
            'title' => 'Faith Basics', 'age_category' => 'all', 'visual_type' => 'icon', 'icon_class' => 'fa-cross',
            'available_from' => '2027-01-10T09:00', 'available_until' => '2027-03-31T17:00', 'pass_mark' => '80',
        ])->assertSessionHasNoErrors();

        $course = Course::query()->where('title', 'Faith Basics')->firstOrFail();
        $this->assertSame('2027-01-10 09:00', $course->available_from->format('Y-m-d H:i'));
        $this->assertSame(80, $course->passMark());
        $this->assertSame('upcoming', $course->availability());

        $this->actingAs($admin)->put(route('admin.courses.update', $course), [
            'title' => 'Faith Basics', 'age_category' => 'all', 'visual_type' => 'icon', 'icon_class' => 'fa-cross',
            'available_from' => '2027-03-31T09:00', 'available_until' => '2027-01-10T09:00', 'pass_mark' => '150',
        ])->assertSessionHasErrors(['available_until', 'pass_mark']);
    }

    public function test_admin_edits_a_lesson_keeping_or_replacing_its_file(): void
    {
        $course = $this->course();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.courses.lessons.store', $course), [
            'lessons' => [['title' => 'Song', 'media_type' => 'audio', 'media_file' => UploadedFile::fake()->create('song.mp3', 50, 'audio/mpeg'), 'is_published' => '1']],
        ])->assertSessionHasNoErrors();
        $lesson = $course->lessons()->firstOrFail();
        $firstPath = $lesson->media_path;

        $this->actingAs($admin)->put(route('admin.courses.lessons.update', [$course, $lesson]), [
            'title' => 'Song of praise', 'media_type' => 'audio', 'duration_minutes' => '30', 'is_published' => '1',
        ])->assertSessionHasNoErrors();
        $lesson->refresh();
        $this->assertSame('Song of praise', $lesson->title);
        $this->assertSame($firstPath, $lesson->media_path);
        $this->assertSame('30 mins', $lesson->durationLabel());

        $this->actingAs($admin)->put(route('admin.courses.lessons.update', [$course, $lesson]), [
            'title' => 'Song of praise', 'media_type' => 'url', 'media_url' => 'https://example.org/song',
        ])->assertSessionHasNoErrors();
        $lesson->refresh();
        $this->assertNull($lesson->media_path);
        Storage::disk(Lesson::MEDIA_DISK)->assertMissing($firstPath);

        $this->actingAs($admin)->put(route('admin.courses.lessons.update', [$course, $lesson]), [
            'title' => 'Song of praise', 'media_type' => 'video',
        ])->assertSessionHasErrors('media_file');
    }

    public function test_only_enrolled_youth_open_lesson_files_once_the_course_opens(): void
    {
        $course = $this->course();
        $lesson = $this->lessonWithFile($course);
        $youth = User::factory()->create();

        $this->actingAs($youth)->get(route('youth.lessons.media', [$course, $lesson]))->assertForbidden();

        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        $this->actingAs($youth)->get(route('youth.lessons.media', [$course, $lesson]))->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="guide.pdf"');

        $course->update(['available_from' => now()->addDay()]);
        $this->actingAs($youth)->get(route('youth.lessons.media', [$course, $lesson]))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.courses.lessons.media', [$course, $lesson]))->assertOk();
    }

    public function test_youth_cannot_complete_lessons_or_enrol_outside_the_course_dates(): void
    {
        $youth = User::factory()->create();
        $upcoming = $this->course(['available_from' => now()->addWeek()]);
        $closed = $this->course(['available_until' => now()->subDay()]);
        foreach ([$upcoming, $closed] as $course) {
            CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        }
        $early = Lesson::create(['course_id' => $upcoming->id, 'title' => 'Next week', 'position' => 1, 'is_published' => true]);
        $late = Lesson::create(['course_id' => $closed->id, 'title' => 'Last month', 'position' => 1, 'is_published' => true]);

        $this->actingAs($youth)->post(route('youth.lessons.complete', $early))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($youth)->post(route('youth.lessons.complete', $late))->assertSessionHas('error');
        $this->assertSame(0, DB::table('lesson_progress')->count());

        $newcomer = User::factory()->create();
        $this->actingAs($newcomer)->post(route('youth.courses.enrol', $closed))->assertSessionHas('error');
        $this->assertFalse(CourseEnrolment::query()->where('user_id', $newcomer->id)->exists());

        Sanctum::actingAs($youth);
        $this->postJson('/api/v1/lessons/'.$early->id.'/complete')->assertStatus(422)->assertJson(['availability' => 'upcoming']);
        $this->postJson('/api/v1/courses/'.$closed->id.'/enrol')->assertStatus(422);
    }

    public function test_certificate_needs_every_lesson_and_the_course_pass_mark(): void
    {
        $course = $this->course(['pass_mark' => 70]);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);
        $quiz = $this->quiz($course, $lesson);
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);

        $this->actingAs($youth)->post(route('youth.lessons.complete', $lesson))->assertSessionHas('success', fn ($m) => str_contains($m, 'Reach 70%'));
        $this->assertFalse(CourseCertificate::query()->where('user_id', $youth->id)->exists());

        // 1 of 2 right: 50%, below the pass mark.
        $this->actingAs($youth)->post(route('youth.courses.quiz.submit', [$course, $quiz]), ['answers' => [$quiz->questions[0]->id => 'Jesus', $quiz->questions[1]->id => 'Saul']])
            ->assertSessionHas('error', fn ($m) => str_contains($m, '50%'));
        $this->assertFalse(CourseCertificate::query()->where('user_id', $youth->id)->exists());

        // Both right: 100%, certificate issued.
        $this->actingAs($youth)->post(route('youth.courses.quiz.submit', [$course, $quiz]), ['answers' => [$quiz->questions[0]->id => 'jesus ', $quiz->questions[1]->id => 'True']])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'certificate is ready'));
        $this->assertTrue(CourseCertificate::query()->where('user_id', $youth->id)->exists());
        $this->assertNotNull(CourseEnrolment::query()->where('user_id', $youth->id)->value('completed_at'));

        $this->actingAs($youth)->get(route('youth.courses.quiz', [$course, $quiz]))->assertOk()
            ->assertSee('Best score 100%')->assertSee('Pass mark 70%');
    }

    public function test_portal_lesson_shows_the_structure_duration_and_quiz(): void
    {
        $course = $this->course(['pass_mark' => 75]);
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'Watch', 'position' => 1, 'is_published' => true, 'duration_minutes' => 45,
            'media_type' => 'url', 'media_url' => 'https://youtu.be/dQw4w9WgXcQ', 'objectives' => "Learn one\nLearn two", 'memory_verse' => 'Psalm 23:1', 'reflection_questions' => "Q one?\nQ two?"]);
        $quiz = $this->quiz($course, $lesson);

        $this->actingAs($youth)->get(route('youth.courses.show', $course))->assertOk()
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('45 mins')
            ->assertSee('By the end of this lesson you will')
            ->assertSee('Learn two')
            ->assertSee('Memory verse')
            ->assertSee('Pass mark')
            ->assertSee(route('youth.courses.quiz', [$course, $quiz]), false);

        $course->update(['available_from' => now()->addDays(3)]);
        $this->actingAs($youth)->get(route('youth.courses.show', $course))->assertOk()
            ->assertSee('This course has not opened yet')
            ->assertDontSee('Learn two')
            ->assertDontSee('Mark complete');
    }

    public function test_api_returns_enrolment_progress_and_full_lessons_only_to_enrolled_youth(): void
    {
        $course = $this->course();
        $lesson = $this->lessonWithFile($course);
        $lesson->update(['duration_minutes' => 60, 'objectives' => "One\nTwo"]);
        $youth = User::factory()->create();

        $this->getJson('/api/v1/courses/'.$course->id)->assertOk()
            ->assertJsonPath('is_enrolled', false)
            ->assertJsonPath('lessons.0.locked', true)
            ->assertJsonPath('lessons.0.duration_label', '60 mins')
            ->assertJsonMissingPath('lessons.0.sections');

        Sanctum::actingAs($youth);
        $this->postJson('/api/v1/courses/'.$course->id.'/enrol')->assertOk()->assertJsonPath('is_enrolled', true);

        $response = $this->getJson('/api/v1/courses/'.$course->id)->assertOk()
            ->assertJsonPath('is_enrolled', true)
            ->assertJsonPath('enrolment.progress_percent', 0)
            ->assertJsonPath('pass_mark', 70)
            ->assertJsonPath('lessons.0.locked', false)
            ->assertJsonPath('lessons.0.sections.0.key', 'objectives')
            ->assertJsonPath('lessons.0.sections.0.items', ['One', 'Two']);

        // The signed file link works without a session or token.
        $fileUrl = $response->json('lessons.0.media_file_url');
        $this->assertNotNull($fileUrl);
        $this->app['auth']->forgetGuards();
        $this->get($fileUrl)->assertOk();
        $this->get(route('api.v1.lessons.media', [$course, $lesson]))->assertForbidden();

        Sanctum::actingAs($youth);
        $this->postJson('/api/v1/lessons/'.$lesson->id.'/complete')->assertOk()->assertJsonPath('progress_percent', 100);
        $this->getJson('/api/v1/courses?enrolled=1')->assertOk()
            ->assertJsonPath('data.0.is_enrolled', true)
            ->assertJsonPath('data.0.enrolment.progress_percent', 100);
    }

    public function test_courses_overview_and_dashboard_show_progress_charts(): void
    {
        $course = $this->course();
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'One', 'position' => 1, 'is_published' => true]);
        foreach (range(1, 3) as $i) {
            $youth = User::factory()->create();
            CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id, 'progress_percent' => $i === 1 ? 0 : 100, 'completed_at' => $i === 3 ? now() : null]);
        }
        DB::table('lesson_progress')->insert(['lesson_id' => $lesson->id, 'user_id' => $youth->id, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.courses.index'))->assertOk()
            ->assertSee('Learner progress by course')
            ->assertSee('New enrolments')
            ->assertSee('33% completed')
            ->assertSee('View as table')
            ->assertSee('data-lesson-rows', false)
            ->assertSee('lessons[0][duration_minutes]', false)
            ->assertSee('lessons[0][memory_verse]', false)
            ->assertSee('Certificate pass mark')
            ->assertSee('lesson-edit-'.$lesson->id, false);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Youth registrations')
            ->assertSee('Course enrolments')
            ->assertSee('Learner progress by course');
    }

    public function test_dashboard_progress_charts_sit_in_tabs_with_their_tables_open(): void
    {
        $course = $this->course();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => User::factory()->create()->id, 'progress_percent' => 100, 'completed_at' => now()]);

        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();

        foreach (['progress-youth', 'progress-enrolments', 'progress-lessons', 'progress-events', 'progress-courses'] as $panel) {
            $response->assertSee('data-tab-target="'.$panel.'"', false)->assertSee('id="'.$panel.'"', false);
        }
        $response->assertSee('<details class="viz-table"  open >', false)
            ->assertSee('Completed %')
            ->assertSee('<tfoot>', false);
    }

    public function test_sidebar_groups_collapse_and_open_the_current_section(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.courses.index'))->assertOk()
            ->assertSee('data-nav-toggle-all', false)
            ->assertSee('Discipleship &amp; Learning', false);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<details class="nav-section has-active" data-nav-group="learning"\s+open data-nav-current\s*>/', $html);
        $this->assertMatchesRegularExpression('/<details class="nav-section " data-nav-group="finance"\s*>/', $html);
        $this->assertMatchesRegularExpression('/class="active"\s+aria-current="page"\s*><i class="fas fa-book-bible" aria-hidden="true"><\/i> Courses/', $html);
    }

    private function course(array $attributes = []): Course
    {
        return Course::create(['title' => 'Foundations '.uniqid(), 'age_category' => 'all', 'is_published' => true, ...$attributes]);
    }

    private function quiz(Course $course, ?Lesson $lesson = null): CourseQuiz
    {
        $quiz = CourseQuiz::create(['course_id' => $course->id, 'lesson_id' => $lesson?->id, 'title' => 'Check-in', 'pass_mark' => 70, 'is_published' => true]);
        $quiz->questions()->create(['question' => 'Who is the Son of God?', 'type' => 'single_choice', 'options' => ['Jesus', 'Moses'], 'correct_answer' => ['Jesus'], 'points' => 1, 'position' => 1]);
        $quiz->questions()->create(['question' => 'Paul wrote Romans.', 'type' => 'true_false', 'options' => null, 'correct_answer' => ['true'], 'points' => 1, 'position' => 2]);

        return $quiz->load('questions');
    }

    private function lessonWithFile(Course $course, int $position = 1): Lesson
    {
        $path = UploadedFile::fake()->create('guide.pdf', 20, 'application/pdf')->store('lessons/'.$course->id, Lesson::MEDIA_DISK);

        return Lesson::create(['course_id' => $course->id, 'title' => 'Guide', 'position' => $position, 'is_published' => true, 'media_type' => 'pdf', 'media_path' => $path, 'media_name' => 'guide.pdf']);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }
}
