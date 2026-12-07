<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrolment;
use App\Models\Lesson;
use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Courses\CourseProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class CourseController extends Controller
{
    public function __construct(private CourseProgress $progress) {}

    /** Published courses; signed-in youth also get their enrolment on each. */
    public function index(Request $request)
    {
        $user = $this->user($request);
        $query = Course::query()->where('is_published', true)->withCount(['lessons' => fn ($q) => $q->where('is_published', true)]);
        if ($user && ($age = YouthProfile::query()->where('user_id', $user->id)->value('age_category'))) {
            $query->whereIn('age_category', ['all', $age]);
        }
        if ($user && $request->boolean('enrolled')) {
            $query->whereIn('id', CourseEnrolment::query()->where('user_id', $user->id)->select('course_id'));
        }

        if ($departmentId = $request->integer('department')) {
            $query->where('course_department_id', $departmentId);
        }

        $page = $query->with(['department:id,name', 'tutors:id,name,profile_photo'])->latest()->paginate(12);
        $enrolments = $user
            ? CourseEnrolment::query()->where('user_id', $user->id)->whereIn('course_id', $page->getCollection()->pluck('id'))->get()->keyBy('course_id')
            : collect();

        $page->getCollection()->transform(fn (Course $course) => [
            ...$course->toArray(),
            ...$this->schedule($course),
            'is_enrolled' => $enrolments->has($course->id),
            'enrolment' => $this->enrolmentJson($enrolments->get($course->id)),
            // "Free", or the tuition, e.g. "UGX 50,000".
            'tuition_label' => $course->tuitionLabel(),
            ...$course->teachingJson(),
        ]);

        return response()->json($page);
    }

    /**
     * One course. Enrolled youth get every lesson in full with their progress;
     * everyone else gets the outline only.
     */
    public function show(Request $request, Course $course)
    {
        abort_unless($course->is_published, 404);
        $user = $this->user($request);
        $enrolment = $user ? CourseEnrolment::query()->where('course_id', $course->id)->where('user_id', $user->id)->first() : null;

        $lessons = $course->lessons()->where('is_published', true)->with('quiz')->get();
        $doneIds = $enrolment
            ? DB::table('lesson_progress')->where('user_id', $user->id)->whereIn('lesson_id', $lessons->pluck('id'))->whereNotNull('completed_at')->pluck('lesson_id')->map(fn ($id) => (int) $id)->all()
            : [];

        $summary = $enrolment ? $this->progress->summary($course, $user) : null;
        $examBest = $enrolment ? \App\Models\QuizAttempt::query()->where('user_id', $user->id)
            ->whereIn('course_quiz_id', $course->quizzes()->exams()->select('id'))
            ->selectRaw('course_quiz_id, MAX(percentage) as best')->groupBy('course_quiz_id')->pluck('best', 'course_quiz_id') : collect();

        $data = [
            ...$course->toArray(),
            ...$this->schedule($course),
            // Department and tutors (name and photo).
            ...$course->teachingJson(),
            'is_enrolled' => (bool) $enrolment,
            'enrolment' => $this->enrolmentJson($enrolment),
            'progress' => $summary,
            // Paid courses: what is due, paid and pending. The certificate waits for the tuition.
            'tuition' => app(\App\Services\Courses\CourseTuition::class)->status($course, $user),
            'certificate' => $enrolment ? CourseCertificate::query()->where('course_id', $course->id)->where('user_id', $user->id)->first(['uuid', 'certificate_number', 'issued_at']) : null,
            'quizzes' => $course->quizzes()->practiceQuizzes()->where('is_published', true)->whereNull('lesson_id')->whereHas('questions')->get(['id', 'title'])
                ->map(fn ($quiz) => ['id' => $quiz->id, 'title' => $quiz->title])->values(),
            'exams' => $course->quizzes()->exams()->where('is_published', true)->whereHas('questions')->withCount('questions')->get()
                ->map(fn ($exam) => [
                    'id' => $exam->id,
                    'title' => $exam->title,
                    'questions_count' => $exam->questions_count,
                    'time_limit_minutes' => $exam->time_limit_minutes,
                    'time_limit_label' => \App\Models\Lesson::durationLabelFor($exam->time_limit_minutes),
                    'unlocked' => (bool) ($summary['exam_unlocked'] ?? false) && $course->availability() !== 'upcoming',
                    'best_percentage' => isset($examBest[$exam->id]) ? (int) $examBest[$exam->id] : null,
                ])->values(),
            'lessons' => $lessons->map(fn (Lesson $lesson, int $index) => $enrolment
                ? $this->lessonJson($course, $lesson, in_array((int) $lesson->id, $doneIds, true), $user)
                : ['id' => $lesson->id, 'title' => $lesson->title, 'position' => $index + 1, 'duration_minutes' => $lesson->duration_minutes, 'duration_label' => $lesson->durationLabel(), 'locked' => true]
            )->values(),
        ];

        return response()->json($data);
    }

    public function enrol(Request $request, Course $course)
    {
        abort_unless($course->is_published, 404);
        if ($course->availability() === 'closed') {
            return response()->json(['message' => $course->lockedMessage()], 422);
        }
        $enrolment = CourseEnrolment::query()->firstOrCreate(['course_id' => $course->id, 'user_id' => $request->user()->id]);

        return response()->json([
            'message' => $enrolment->wasRecentlyCreated ? 'You are now enrolled in '.$course->title.'.' : 'You are already enrolled in '.$course->title.'.',
            'is_enrolled' => true,
            'enrolment' => $this->enrolmentJson($enrolment),
        ]);
    }

    public function completeLesson(Request $request, Lesson $lesson)
    {
        abort_unless($lesson->is_published && $lesson->course?->is_published, 404);
        $course = $lesson->course;
        if (! $course->isOpen()) {
            return response()->json(['message' => $course->lockedMessage(), 'availability' => $course->availability()], 422);
        }
        if (! CourseEnrolment::query()->where('course_id', $course->id)->where('user_id', $request->user()->id)->exists()) {
            return response()->json(['message' => 'Enrol in this course first.'], 403);
        }

        if ($reason = app(\App\Services\Courses\LessonAssignments::class)->completionBlock($lesson, $request->user())) {
            return response()->json(['message' => $reason, 'assignment_required' => true], 422);
        }
        $summary = $this->progress->markLessonComplete($lesson, $request->user());

        return response()->json([
            'message' => match (true) {
                $summary['certificate_awaiting_payment'] => 'Course completed. Pay the course tuition to receive your certificate.',
                $summary['completed'] => 'Course completed. Your certificate is ready.',
                $summary['lessons_done'] >= $summary['lessons_total'] && ! $summary['passed'] => $summary['has_exam'] ? 'All lessons done. The final exam is now open: pass it with '.$summary['pass_mark'].'% to get your certificate.' : 'All lessons done. Reach '.$summary['pass_mark'].'% in the quizzes to get your certificate.',
                default => 'Lesson completed.',
            },
            'progress_percent' => $summary['progress_percent'],
            'progress' => $summary,
        ]);
    }

    /** Hands in a lesson assignment: a written answer and/or a file (multipart). */
    public function submitAssignment(Request $request, Lesson $lesson, \App\Services\Courses\LessonAssignments $assignments)
    {
        abort_unless($lesson->is_published && $lesson->course?->is_published, 404);
        if ($reason = $assignments->submitBlock($lesson, $request->user())) {
            return response()->json(['message' => $reason], 422);
        }
        $data = $request->validate($assignments->rules($lesson), $assignments->messages());
        $submission = $assignments->submit($lesson, $request->user(), $data['body'] ?? null, $request->file('file'));

        return response()->json(['message' => 'Assignment handed in. A leader will review it.', 'submission' => $submission->toApi()], 201);
    }

    /** A lesson file for the app, through a link that works for two hours. */
    public function media(Request $request, Course $course, Lesson $lesson, \App\Services\Courses\LessonMedia $media)
    {
        abort_unless($request->hasValidSignature(), 403);
        abort_unless($course->is_published && $lesson->is_published && $lesson->course_id === $course->id, 404);
        abort_if($course->availability() === 'upcoming', 403);

        return $media->respond($lesson);
    }

    private function lessonJson(Course $course, Lesson $lesson, bool $done, ?User $user = null): array
    {
        $fileUrl = $lesson->hasFile() && $course->availability() !== 'upcoming'
            ? URL::temporarySignedRoute('api.v1.lessons.media', now()->addHours(2), ['course' => $course->id, 'lesson' => $lesson->id])
            : null;

        return [
            'id' => $lesson->id,
            'title' => $lesson->title,
            'position' => (int) $lesson->position,
            'duration_minutes' => $lesson->duration_minutes,
            'duration_label' => $lesson->durationLabel(),
            'locked' => $course->availability() === 'upcoming',
            'is_completed' => $done,
            'sections' => $lesson->filledSections(),
            'body' => $lesson->body,
            'media_type' => $lesson->media_type,
            'media_name' => $lesson->media_name,
            'media_url' => $lesson->media_type === 'url' || ! $lesson->media_type ? $lesson->media_url : null,
            'media_file_url' => $fileUrl,
            'quiz' => $lesson->quiz ? ['id' => $lesson->quiz->id, 'title' => $lesson->quiz->title] : null,
            'assignment' => $lesson->hasAssignment() ? [
                'instructions' => $lesson->assignment_instructions,
                'submission_type' => $lesson->submissionType(),
                'submission_type_label' => Lesson::SUBMISSION_TYPES[$lesson->submissionType()],
                'required' => (bool) $lesson->assignment_required,
                'submission' => $user ? \App\Models\LessonAssignmentSubmission::query()->where('lesson_id', $lesson->id)->where('user_id', $user->id)->first()?->toApi() : null,
            ] : null,
        ];
    }

    private function schedule(Course $course): array
    {
        return [
            'availability' => $course->availability(),
            'period_label' => $course->periodLabel(),
            'pass_mark' => $course->passMark(),
            'locked_message' => $course->lockedMessage(),
        ];
    }

    private function enrolmentJson(?CourseEnrolment $enrolment): ?array
    {
        return $enrolment ? [
            'progress_percent' => (int) $enrolment->progress_percent,
            'completed_at' => $enrolment->completed_at?->toIso8601String(),
            'enrolled_at' => $enrolment->created_at?->toIso8601String(),
        ] : null;
    }

    /** The signed-in user on public routes, when the app sends its token. */
    private function user(Request $request): ?User
    {
        return $request->user() ?? auth('sanctum')->user();
    }
}
