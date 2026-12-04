<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrolment;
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

    public function test_admin_adds_several_lessons_at_once_with_periods_files_and_links(): void
    {
        $course = $this->course();

        $this->actingAs($this->admin())->post(route('admin.courses.lessons.store', $course), [
            'lessons' => [
                0 => ['title' => 'Who is Jesus?', 'media_type' => 'url', 'media_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'is_published' => '1'],
                3 => ['title' => 'Prayer', 'media_type' => 'pdf', 'media_file' => UploadedFile::fake()->create('prayer-guide.pdf', 120, 'application/pdf'),
                    'available_from' => '2026-12-10T09:00', 'available_until' => '2026-12-20T17:00', 'is_published' => '1'],
                7 => ['title' => 'Draft notes', 'body' => 'Coming later'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', '3 lessons added.');

        $lessons = $course->lessons()->get();
        $this->assertSame(['Who is Jesus?', 'Prayer', 'Draft notes'], $lessons->pluck('title')->all());
        $this->assertSame([1, 2, 3], $lessons->pluck('position')->map(fn ($p) => (int) $p)->all());

        [$link, $pdf, $draft] = $lessons->all();
        $this->assertSame('url', $link->media_type);
        $this->assertNull($link->media_path);
        $this->assertSame('pdf', $pdf->media_type);
        $this->assertSame('prayer-guide.pdf', $pdf->media_name);
        Storage::disk(Lesson::MEDIA_DISK)->assertExists($pdf->media_path);
        $this->assertSame('2026-12-10 09:00', $pdf->available_from->format('Y-m-d H:i'));
        $this->assertSame('2026-12-20 17:00', $pdf->available_until->format('Y-m-d H:i'));
        $this->assertFalse($draft->is_published);
        $this->assertNull($draft->media_type);
    }

    public function test_lesson_rows_are_validated_per_media_type_and_period(): void
    {
        $course = $this->course();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.courses.lessons.store', $course), [
            'lessons' => [
                ['title' => 'Video', 'media_type' => 'video', 'media_file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
                ['title' => 'Link', 'media_type' => 'url'],
                ['title' => 'Backwards', 'available_from' => '2026-12-20T09:00', 'available_until' => '2026-12-10T09:00'],
                ['title' => 'No file', 'media_type' => 'audio'],
            ],
        ])->assertSessionHasErrors(['lessons.0.media_file', 'lessons.1.media_url', 'lessons.2.available_until', 'lessons.3.media_file']);

        $this->assertSame(0, $course->lessons()->count());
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

        // Same type, no new file: the saved file stays.
        $this->actingAs($admin)->put(route('admin.courses.lessons.update', [$course, $lesson]), [
            'title' => 'Song of praise', 'media_type' => 'audio', 'available_until' => '2027-01-31T23:59', 'is_published' => '1',
        ])->assertSessionHasNoErrors();
        $lesson->refresh();
        $this->assertSame('Song of praise', $lesson->title);
        $this->assertSame($firstPath, $lesson->media_path);
        $this->assertSame('2027-01-31 23:59', $lesson->available_until->format('Y-m-d H:i'));

        // Switching to a link removes the old file.
        $this->actingAs($admin)->put(route('admin.courses.lessons.update', [$course, $lesson]), [
            'title' => 'Song of praise', 'media_type' => 'url', 'media_url' => 'https://example.org/song',
        ])->assertSessionHasNoErrors();
        $lesson->refresh();
        $this->assertSame('url', $lesson->media_type);
        $this->assertNull($lesson->media_path);
        Storage::disk(Lesson::MEDIA_DISK)->assertMissing($firstPath);

        // Switching to a file type needs a file.
        $this->actingAs($admin)->put(route('admin.courses.lessons.update', [$course, $lesson]), [
            'title' => 'Song of praise', 'media_type' => 'video',
        ])->assertSessionHasErrors('media_file');
    }

    public function test_only_enrolled_youth_open_lesson_files_while_the_lesson_is_open(): void
    {
        $course = $this->course();
        $lesson = $this->lessonWithFile($course);
        $youth = User::factory()->create();

        $this->actingAs($youth)->get(route('youth.lessons.media', [$course, $lesson]))->assertForbidden();

        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        $this->actingAs($youth)->get(route('youth.lessons.media', [$course, $lesson]))->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="guide.pdf"');

        $lesson->update(['available_from' => now()->addDay()]);
        $this->actingAs($youth)->get(route('youth.lessons.media', [$course, $lesson]))->assertForbidden();

        $lesson->update(['available_from' => now()->subDays(5), 'available_until' => now()->subDay()]);
        $this->actingAs($youth)->get(route('youth.lessons.media', [$course, $lesson]))->assertForbidden();

        // Admins can always preview it.
        $this->actingAs($this->admin())->get(route('admin.courses.lessons.media', [$course, $lesson]))->assertOk();
    }

    public function test_youth_cannot_complete_a_lesson_outside_its_period(): void
    {
        $course = $this->course();
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        $upcoming = Lesson::create(['course_id' => $course->id, 'title' => 'Next week', 'position' => 1, 'is_published' => true, 'available_from' => now()->addWeek()]);
        $closed = Lesson::create(['course_id' => $course->id, 'title' => 'Last month', 'position' => 2, 'is_published' => true, 'available_until' => now()->subMonth()]);

        $this->actingAs($youth)->post(route('youth.lessons.complete', $upcoming))
            ->assertRedirect()->assertSessionHas('error');
        $this->actingAs($youth)->post(route('youth.lessons.complete', $closed))->assertSessionHas('error');
        $this->assertSame(0, DB::table('lesson_progress')->count());

        Sanctum::actingAs($youth);
        $this->postJson('/api/v1/lessons/'.$upcoming->id.'/complete')->assertStatus(422)->assertJson(['availability' => 'upcoming']);
        $this->getJson('/api/v1/courses/'.$course->id)->assertOk()
            ->assertJsonPath('lessons.0.availability', 'upcoming')
            ->assertJsonPath('lessons.1.availability', 'closed');
    }

    public function test_portal_shows_locked_lessons_and_media_players(): void
    {
        $course = $this->course();
        $youth = User::factory()->create();
        CourseEnrolment::create(['course_id' => $course->id, 'user_id' => $youth->id]);
        $video = Lesson::create(['course_id' => $course->id, 'title' => 'Watch', 'position' => 1, 'is_published' => true, 'media_type' => 'url', 'media_url' => 'https://youtu.be/dQw4w9WgXcQ']);
        $locked = Lesson::create(['course_id' => $course->id, 'title' => 'Locked one', 'position' => 2, 'is_published' => true, 'body' => 'Secret body text', 'available_from' => now()->addDays(3)]);
        $pdf = $this->lessonWithFile($course, 3);

        $this->actingAs($youth)->get(route('youth.courses.show', $course))->assertOk()
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('Opens '.$locked->available_from->format('j M'));

        $this->actingAs($youth)->get(route('youth.courses.show', ['course' => $course, 'lesson' => $locked->id]))->assertOk()
            ->assertSee('This lesson is not open yet')
            ->assertDontSee('Secret body text')
            ->assertDontSee('Mark complete');

        $this->actingAs($youth)->get(route('youth.courses.show', ['course' => $course, 'lesson' => $pdf->id]))->assertOk()
            ->assertSee(route('youth.lessons.media', [$course, $pdf]), false)
            ->assertSee('<iframe', false);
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
            ->assertSee('Lessons completed')
            ->assertSee('33% completed')
            ->assertSee('View as table')
            ->assertSee('data-lesson-rows', false)
            ->assertSee('lessons[0][media_type]', false)
            ->assertSee('Add another lesson')
            ->assertSee('lesson-edit-'.$lesson->id, false);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Youth registrations')
            ->assertSee('Course enrolments')
            ->assertSee('Event registrations')
            ->assertSee('Learner progress by course');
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

    private function course(): Course
    {
        return Course::create(['title' => 'Foundations', 'age_category' => 'all', 'is_published' => true]);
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
