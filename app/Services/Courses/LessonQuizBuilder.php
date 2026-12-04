<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Models\CourseQuiz;
use App\Models\Lesson;
use Illuminate\Validation\ValidationException;

/**
 * The quick multiple-choice quiz written in the lesson form's Quiz tab.
 * Rows with no question are ignored; it is only used for a lesson that has no quiz yet.
 */
final class LessonQuizBuilder
{
    public const QUESTIONS = 5;

    public const OPTIONS = 4;

    public function rules(string $prefix): array
    {
        $key = fn (string $field) => $prefix === '' ? $field : $prefix.'.'.$field;

        return [
            $key('quiz_questions') => ['nullable', 'array', 'max:'.self::QUESTIONS],
            $key('quiz_questions.*.question') => ['nullable', 'string', 'max:500'],
            $key('quiz_questions.*.options') => ['nullable', 'array', 'max:'.self::OPTIONS],
            $key('quiz_questions.*.options.*') => ['nullable', 'string', 'max:190'],
            $key('quiz_questions.*.correct') => ['nullable', 'integer', 'min:0', 'max:'.(self::OPTIONS - 1)],
        ];
    }

    /**
     * The filled questions, checked: each needs two or more answers and the right one marked.
     *
     * @return list<array{question:string, options:list<string>, correct:string}>
     */
    public function questions(array $rows, string $errorKey): array
    {
        $questions = [];
        foreach (array_values($rows) as $number => $row) {
            $text = trim((string) ($row['question'] ?? ''));
            if ($text === '') continue;
            $options = array_map(fn ($o) => trim((string) $o), (array) ($row['options'] ?? []));
            $filled = array_values(array_filter($options, fn ($o) => $o !== ''));
            $correct = isset($row['correct']) && $row['correct'] !== '' ? ($options[(int) $row['correct']] ?? '') : '';
            if (count($filled) < 2) {
                throw ValidationException::withMessages([$errorKey => 'Quiz question '.($number + 1).' needs at least two answers.']);
            }
            if ($correct === '') {
                throw ValidationException::withMessages([$errorKey => 'Choose the right answer for quiz question '.($number + 1).'.']);
            }
            $questions[] = ['question' => $text, 'options' => $filled, 'correct' => $correct];
        }

        return $questions;
    }

    /** Creates the lesson's quiz from checked questions, if it has none yet. */
    public function create(Lesson $lesson, array $questions, bool $publish): ?CourseQuiz
    {
        if ($questions === [] || CourseQuiz::query()->where('lesson_id', $lesson->id)->exists()) return null;

        $quiz = CourseQuiz::create([
            'course_id' => $lesson->course_id,
            'lesson_id' => $lesson->id,
            'kind' => 'quiz',
            'title' => mb_substr($lesson->title.' quiz', 0, 190),
            'pass_mark' => $lesson->course?->passMark() ?? 70,
            'is_published' => $publish,
        ]);
        foreach ($questions as $i => $question) {
            $quiz->questions()->create([
                'question' => $question['question'],
                'type' => 'single_choice',
                'options' => $question['options'],
                'correct_answer' => [$question['correct']],
                'points' => 1,
                'position' => $i + 1,
            ]);
        }

        return $quiz;
    }
}
