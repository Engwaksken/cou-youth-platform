<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\LessonAssignmentSubmission;
use App\Services\Courses\LessonAssignments;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Leaders review the assignments youth hand in for a course's lessons. */
class LessonAssignmentController extends Controller
{
    public function __construct(private LessonAssignments $assignments, private HierarchyScopeService $scope) {}

    public function index(Request $request, Course $course): View
    {
        $this->authorise($request, $course);
        $status = array_key_exists((string) $request->query('status'), LessonAssignmentSubmission::STATUSES) ? $request->query('status') : null;
        $lessonId = $request->integer('lesson') ?: null;

        $base = LessonAssignmentSubmission::query()->whereIn('lesson_id', $course->lessons()->select('id'));
        $submissions = (clone $base)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($lessonId, fn ($q) => $q->where('lesson_id', $lessonId))
            ->with(['lesson:id,title,position,assignment_instructions,assignment_submission', 'user:id,name,email', 'reviewer:id,name'])
            ->orderByRaw("CASE WHEN status = 'submitted' THEN 0 ELSE 1 END")
            ->latest('submitted_at')
            ->paginate(20)->withQueryString();

        return view('admin.courses.assignments', [
            'course' => $course,
            'submissions' => $submissions,
            'counts' => (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'lessons' => $course->lessons()->whereNotNull('assignment_instructions')->get(['id', 'title', 'position']),
            'filters' => ['status' => $status, 'lesson' => $lessonId],
        ]);
    }

    public function review(Request $request, Course $course, LessonAssignmentSubmission $submission): RedirectResponse
    {
        $this->authorise($request, $course, $submission);
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'needs_changes'])],
            'feedback' => ['nullable', 'required_if:status,needs_changes', 'string', 'max:5000'],
        ], ['feedback.required_if' => 'Tell the youth what to change.']);

        $this->assignments->review($submission, $request->user(), $data['status'], $data['feedback'] ?? null);

        return back()->with('success', $data['status'] === 'approved' ? 'Assignment approved.' : 'Sent back for changes.');
    }

    public function file(Request $request, Course $course, LessonAssignmentSubmission $submission)
    {
        $this->authorise($request, $course, $submission);

        return $this->assignments->download($submission);
    }

    private function authorise(Request $request, Course $course, ?LessonAssignmentSubmission $submission = null): void
    {
        abort_if($submission && $submission->lesson?->course_id !== $course->id, 404);
        abort_unless($this->scope->canManage($request->user(), $course->organisation_unit_id === null ? null : (int) $course->organisation_unit_id), 403);
    }
}
