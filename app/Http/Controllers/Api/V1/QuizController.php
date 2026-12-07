<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CourseQuiz;
use App\Models\QuizAttempt;
use App\Services\Courses\CourseProgress;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(private CourseProgress $progress) {}

    public function show(Request $request, CourseQuiz $quiz)
    {
        abort_unless($quiz->is_published && $quiz->course?->is_published, 404);
        $user = $request->user();
        $reason = $this->progress->lockReason($quiz, $user);
        // A final exam stays hidden until it opens.
        if ($quiz->isExam() && $reason !== null) {
            return response()->json(['message' => $reason, 'locked' => true], 403);
        }
        $best = QuizAttempt::query()->where('course_quiz_id', $quiz->id)->where('user_id', $user->id)->max('percentage');

        return response()->json([
            'quiz' => $quiz->load(['questions' => fn ($q) => $q->select('id', 'course_quiz_id', 'question', 'type', 'options', 'points', 'position')]),
            'kind' => $quiz->isExam() ? 'exam' : 'quiz',
            'pass_mark' => $quiz->course->passMark(),
            'best_percentage' => $best === null ? null : (int) $best,
            'attempts_used' => QuizAttempt::query()->where('course_quiz_id', $quiz->id)->where('user_id', $user->id)->count(),
            'attempts_remaining' => $this->progress->attemptsLeft($quiz, $user),
            'can_submit' => $reason === null,
            'locked_reason' => $reason,
            'time_limit_minutes' => $quiz->time_limit_minutes,
            // The clock starts when the youth opens an exam they may sit.
            'seconds_left' => $reason === null && $quiz->isExam() ? $this->progress->startTimer($quiz, $user) : null,
        ]);
    }

    public function submit(Request $request, CourseQuiz $quiz)
    {
        abort_unless($quiz->is_published && $quiz->course?->is_published, 404);
        $course = $quiz->course;
        if ($reason = $this->progress->lockReason($quiz, $request->user())) {
            return response()->json(['message' => $reason], 422);
        }
        $data = $request->validate(['answers' => $quiz->time_limit_minutes ? 'nullable|array' : 'required|array']);

        $late = $this->progress->isLate($quiz, $request->user());
        $attempt = $this->progress->gradeQuiz($quiz, $request->user(), $data['answers'] ?? []);
        $summary = $this->progress->refresh($course, $request->user());

        return response()->json([
            'message' => match (true) {
                $late => 'Time ran out before your answers arrived, so this attempt scores 0%.',
                $attempt->passed => 'You scored '.$attempt->percentage.'%. Well done, you passed.'.($summary['certificate_issued'] ? ' Your certificate is ready.' : ($summary['certificate_awaiting_payment'] ? ' Pay the course tuition to receive your certificate.' : '')),
                default => 'You scored '.$attempt->percentage.'%. The pass mark is '.$course->passMark().'%.',
            },
            'attempt' => $attempt,
            'progress' => $summary,
        ], 201);
    }
}
