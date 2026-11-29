<?php

declare(strict_types=1);

namespace App\Services\Academy;

use App\Models\AcademyTrack;
use App\Models\CourseEnrolment;
use App\Models\CourseQuiz;
use App\Models\QuizAttempt;
use App\Models\User;

/**
 * Works out how far a member is through a leadership track. A course counts as
 * done when the member has completed it and passed each of its published quizzes.
 */
final class AcademyProgress
{
    /**
     * @return array{courses: list<array{course: \App\Models\Course, enrolled: bool, completed: bool, quizzes_total: int, quizzes_passed: int, done: bool}>, done: int, total: int, complete: bool}
     */
    public function for(AcademyTrack $track, User $user): array
    {
        $courses = $track->relationLoaded('courses') ? $track->courses : $track->courses()->get();
        $courseIds = $courses->pluck('id');

        $enrolments = CourseEnrolment::query()
            ->where('user_id', $user->id)
            ->whereIn('course_id', $courseIds)
            ->get()
            ->keyBy('course_id');

        $quizzes = CourseQuiz::query()
            ->whereIn('course_id', $courseIds)
            ->where('is_published', true)
            ->get(['id', 'course_id']);

        $passedQuizIds = QuizAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('course_quiz_id', $quizzes->pluck('id'))
            ->where('passed', true)
            ->pluck('course_quiz_id')
            ->unique();

        $rows = [];
        foreach ($courses as $course) {
            $enrolment = $enrolments->get($course->id);
            $courseQuizzes = $quizzes->where('course_id', $course->id);
            $passed = $courseQuizzes->whereIn('id', $passedQuizIds)->count();
            $completed = $enrolment?->completed_at !== null;

            $rows[] = [
                'course' => $course,
                'enrolled' => $enrolment !== null,
                'completed' => $completed,
                'quizzes_total' => $courseQuizzes->count(),
                'quizzes_passed' => $passed,
                'done' => $completed && $passed === $courseQuizzes->count(),
            ];
        }

        $done = count(array_filter($rows, fn (array $row): bool => $row['done']));

        return [
            'courses' => $rows,
            'done' => $done,
            'total' => count($rows),
            'complete' => $rows !== [] && $done === count($rows),
        ];
    }
}
