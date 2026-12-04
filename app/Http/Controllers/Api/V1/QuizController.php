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
        $best = QuizAttempt::query()->where('course_quiz_id', $quiz->id)->where('user_id', $user->id)->max('percentage');

        return response()->json([
            'quiz' => $quiz->load(['questions' => fn ($q) => $q->select('id', 'course_quiz_id', 'question', 'type', 'options', 'points', 'position')]),
            'pass_mark' => $quiz->course->passMark(),
            'best_percentage' => $best === null ? null : (int) $best,
            'attempts_used' => QuizAttempt::query()->where('course_quiz_id', $quiz->id)->where('user_id', $user->id)->count(),
            'attempts_remaining' => $this->progress->attemptsLeft($quiz, $user),
            'can_submit' => $quiz->course->isOpen(),
        ]);
    }

    public function submit(Request $request, CourseQuiz $quiz)
    {
        abort_unless($quiz->is_published && $quiz->course?->is_published, 404);
        $course = $quiz->course;
        abort_unless($course->isOpen(), 422, $course->lockedMessage() ?? 'This course is not open.');
        abort_if($this->progress->attemptsLeft($quiz, $request->user()) === 0, 422, 'Maximum quiz attempts reached.');
        $data = $request->validate(['answers' => 'required|array']);

        $attempt = $this->progress->gradeQuiz($quiz, $request->user(), $data['answers']);
        $summary = $this->progress->refresh($course, $request->user());

        return response()->json([
            'message' => $attempt->passed
                ? 'You scored '.$attempt->percentage.'%. Well done, you passed.'
                : 'You scored '.$attempt->percentage.'%. The pass mark is '.$course->passMark().'%.',
            'attempt' => $attempt,
            'progress' => $summary,
        ], 201);
    }
}
