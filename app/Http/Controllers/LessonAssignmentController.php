<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Lesson;
use App\Services\Courses\LessonAssignments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Youth hand in lesson assignments from the portal. */
class LessonAssignmentController extends Controller
{
    public function __construct(private LessonAssignments $assignments) {}

    public function store(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $back = redirect()->to(route('youth.courses.show', ['course' => $course, 'lesson' => $lesson->id]).'#assignment');
        if ($reason = $this->assignments->submitBlock($lesson, $request->user())) {
            return $back->with('error', $reason);
        }

        $data = $request->validate($this->assignments->rules($lesson), $this->assignments->messages());
        $this->assignments->submit($lesson, $request->user(), $data['body'] ?? null, $request->file('file'));

        return $back->with('success', 'Assignment handed in. A leader will review it.');
    }

    public function file(Request $request, Course $course, Lesson $lesson)
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $submission = $this->assignments->submissionFor($lesson, $request->user());
        abort_unless($submission, 404);

        return $this->assignments->download($submission);
    }
}
