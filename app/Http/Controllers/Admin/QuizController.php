<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseQuiz;
use App\Models\QuizQuestion;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(private \App\Services\Access\CourseAccess $access) {}

    public function index(Request $request, Course $course)
    {
        $this->authorise($request, $course);
        return view('admin.quizzes.index', [
            'course' => $course,
            'quizzes' => $course->hasMany(CourseQuiz::class)->with('questions', 'lesson')->get(),
            'lessons' => $course->lessons()->get(['id', 'title', 'position']),
        ]);
    }

    public function store(Request $request, Course $course)
    {
        $this->authorise($request, $course);
        $data = $this->quizData($request);
        abort_if(! empty($data['lesson_id']) && ! $course->lessons()->whereKey($data['lesson_id'])->exists(), 422, 'That lesson is not in this course.');
        $course->hasMany(CourseQuiz::class)->create([...$data, 'is_published' => $request->boolean('is_published')]);
        return back()->with('success', 'Quiz created.');
    }

    public function update(Request $request, CourseQuiz $quiz)
    {
        $this->authorise($request, $quiz->course);
        $data = $this->quizData($request);
        abort_if(! empty($data['lesson_id']) && ! $quiz->course->lessons()->whereKey($data['lesson_id'])->exists(), 422, 'That lesson is not in this course.');
        $quiz->update([...$data, 'is_published' => $request->boolean('is_published')]);
        return back()->with('success', 'Quiz updated.');
    }

    public function storeQuestion(Request $request, CourseQuiz $quiz)
    {
        $this->authorise($request, $quiz->course);
        $data = $this->questionData($request);
        $quiz->questions()->create([
            ...$data,
            'correct_answer' => $this->normaliseAnswer($data['correct_answer']),
            'position' => $data['position'] ?? ($quiz->questions()->max('position') + 1),
        ]);
        return back()->with('success', 'Question added.');
    }

    public function updateQuestion(Request $request, CourseQuiz $quiz, QuizQuestion $question)
    {
        $this->authorise($request, $quiz->course);
        abort_unless($question->course_quiz_id === $quiz->id, 404);
        $data = $this->questionData($request);
        $question->update([
            ...$data,
            'correct_answer' => $this->normaliseAnswer($data['correct_answer']),
            'position' => $data['position'] ?? $question->position,
        ]);
        return back()->with('success', 'Question updated.');
    }

    public function destroy(Request $request, CourseQuiz $quiz)
    {
        $this->authorise($request, $quiz->course);
        $quiz->delete();
        return back()->with('success', 'Quiz deleted.');
    }

    public function destroyQuestion(Request $request, CourseQuiz $quiz, QuizQuestion $question)
    {
        $this->authorise($request, $quiz->course);
        abort_unless($question->course_quiz_id === $quiz->id, 404);
        $question->delete();
        return back()->with('success', 'Question deleted.');
    }

    /** The course's admins and its tutors. */
    private function authorise(Request $request, ?Course $course): void
    {
        abort_unless($course && $this->access->canTeach($request->user(), $course), 403);
    }

    private function quizData(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:190',
            'pass_mark' => 'required|integer|min:1|max:100',
            'max_attempts' => 'nullable|integer|min:1|max:20',
            'lesson_id' => 'nullable|integer|exists:lessons,id',
            'kind' => 'nullable|in:quiz,exam',
            'time_limit_minutes' => 'nullable|integer|in:15,30,45,60,90,120,180',
            'is_published' => 'sometimes|boolean',
        ]);
        // A final exam covers the whole course; only exams are timed.
        $data['kind'] = ($data['kind'] ?? 'quiz') === 'exam' ? 'exam' : 'quiz';
        if ($data['kind'] === 'exam') {
            $data['lesson_id'] = null;
        } else {
            $data['time_limit_minutes'] = null;
        }

        return $data;
    }

    private function questionData(Request $request): array
    {
        return $request->validate([
            'question' => 'required|string',
            'type' => 'required|in:single_choice,true_false,text',
            'options' => 'nullable|array',
            'correct_answer' => 'required',
            'points' => 'required|integer|min:1|max:100',
            'position' => 'nullable|integer|min:1',
        ]);
    }

    private function normaliseAnswer(mixed $answer): array
    {
        return is_array($answer) ? $answer : [(string) $answer];
    }
}
