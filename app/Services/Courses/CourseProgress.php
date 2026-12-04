<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use Illuminate\Support\Facades\DB;

/**
 * A youth's progress in a course: lessons done, quiz score against the course
 * pass mark, and the certificate once both are met.
 *
 * Course score = the average of the best result on each published quiz (a quiz
 * not yet taken counts as 0). A course with no quizzes needs only its lessons.
 */
final class CourseProgress
{
    public function __construct(private CertificateService $certificates) {}

    public function markLessonComplete(Lesson $lesson, User $user): array
    {
        DB::table('lesson_progress')->updateOrInsert(
            ['lesson_id' => $lesson->id, 'user_id' => $user->id],
            ['completed_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        );

        return $this->refresh($lesson->course, $user);
    }

    /**
     * Recalculates and stores progress, and issues the certificate when earned.
     *
     * @return array{progress_percent: int, lessons_total: int, lessons_done: int, score: ?int, pass_mark: int, quizzes_total: int, quizzes_passed: int, passed: bool, completed: bool, certificate_issued: bool}
     */
    public function refresh(Course $course, User $user): array
    {
        $summary = $this->summary($course, $user);

        $enrolment = CourseEnrolment::query()->firstOrCreate(['course_id' => $course->id, 'user_id' => $user->id]);
        $enrolment->update([
            'progress_percent' => $summary['progress_percent'],
            'completed_at' => $summary['completed'] ? ($enrolment->completed_at ?? now()) : null,
        ]);

        $issued = false;
        if ($summary['completed']) {
            $issued = ! CourseCertificate::query()->where('course_id', $course->id)->where('user_id', $user->id)->exists();
            $this->certificates->issue($course, $user);
        }

        return [...$summary, 'certificate_issued' => $issued];
    }

    /** Progress without saving anything. */
    public function summary(Course $course, User $user): array
    {
        $lessonIds = $course->lessons()->where('is_published', true)->pluck('id');
        $total = $lessonIds->count();
        $done = $total === 0 ? 0 : DB::table('lesson_progress')
            ->where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->whereNotNull('completed_at')
            ->count();
        $progress = $total === 0 ? 0 : (int) round($done / $total * 100);

        $quizIds = $course->quizzes()->where('is_published', true)->whereHas('questions')->pluck('id');
        $best = QuizAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('course_quiz_id', $quizIds)
            ->selectRaw('course_quiz_id, MAX(percentage) as best')
            ->groupBy('course_quiz_id')
            ->pluck('best', 'course_quiz_id');

        $passMark = $course->passMark();
        $score = $quizIds->isEmpty() ? null : (int) round($quizIds->sum(fn ($id) => (int) ($best[$id] ?? 0)) / $quizIds->count());
        $passed = $score === null || $score >= $passMark;

        return [
            'progress_percent' => $progress,
            'lessons_total' => $total,
            'lessons_done' => $done,
            'score' => $score,
            'pass_mark' => $passMark,
            'quizzes_total' => $quizIds->count(),
            'quizzes_passed' => $quizIds->filter(fn ($id) => (int) ($best[$id] ?? -1) >= $passMark)->count(),
            'passed' => $passed,
            'completed' => $total > 0 && $done >= $total && $passed,
        ];
    }

    /**
     * Marks a quiz and records the attempt. Answers are keyed by question id.
     *
     * @param  array<int|string, mixed>  $answers
     */
    public function gradeQuiz(CourseQuiz $quiz, User $user, array $answers): QuizAttempt
    {
        $questions = $quiz->questions()->get();
        $total = max(1, (int) $questions->sum('points'));
        $score = 0;
        foreach ($questions as $question) {
            $given = $answers[(string) $question->id] ?? $answers[$question->id] ?? null;
            if ($this->normalise($given) === $this->normalise($question->correct_answer)) {
                $score += (int) $question->points;
            }
        }
        $percentage = (int) round($score / $total * 100);
        $passMark = $quiz->course?->passMark() ?? (int) $quiz->pass_mark;

        return QuizAttempt::create([
            'course_quiz_id' => $quiz->id,
            'user_id' => $user->id,
            'score' => $score,
            'percentage' => $percentage,
            'passed' => $percentage >= $passMark,
            'answers' => $answers,
            'submitted_at' => now(),
        ]);
    }

    public function attemptsLeft(CourseQuiz $quiz, User $user): ?int
    {
        if (! $quiz->max_attempts) return null;

        return max(0, (int) $quiz->max_attempts - QuizAttempt::query()->where('course_quiz_id', $quiz->id)->where('user_id', $user->id)->count());
    }

    private function normalise(mixed $value): string
    {
        if (is_array($value)) {
            $value = array_map(fn ($v) => mb_strtolower(trim((string) $v)), $value);
            sort($value);

            return count($value) === 1 ? $value[0] : json_encode(array_values($value));
        }

        return mb_strtolower(trim((string) $value));
    }
}
