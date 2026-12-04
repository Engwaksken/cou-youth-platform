<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Models\CourseEnrolment;
use App\Models\Lesson;
use App\Models\LessonAssignmentSubmission;
use App\Models\User;
use App\Services\Notifications\PlatformUpdateNotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lesson assignments: youth hand in a written answer or a file, and a leader
 * approves it or asks for changes. A required assignment must be handed in
 * (not yet approved) before the lesson can be marked complete.
 */
final class LessonAssignments
{
    public function submissionFor(Lesson $lesson, User $user): ?LessonAssignmentSubmission
    {
        return LessonAssignmentSubmission::query()->where('lesson_id', $lesson->id)->where('user_id', $user->id)->first();
    }

    /** Why the lesson cannot be marked complete yet, or null. */
    public function completionBlock(Lesson $lesson, User $user): ?string
    {
        if (! $lesson->hasAssignment() || ! $lesson->assignment_required) return null;

        return $this->submissionFor($lesson, $user) ? null : 'Hand in this lesson\'s assignment before marking it complete.';
    }

    /** Why the youth cannot hand in (or change) the assignment, or null. */
    public function submitBlock(Lesson $lesson, User $user): ?string
    {
        $course = $lesson->course;
        if (! $lesson->is_published || ! $course?->is_published || ! $lesson->hasAssignment()) return 'This lesson has no assignment.';
        if (! $course->isOpen()) return $course->lockedMessage() ?? 'This course is not open.';
        if (! CourseEnrolment::query()->where('course_id', $course->id)->where('user_id', $user->id)->exists()) return 'Enrol in this course first.';
        if ($this->submissionFor($lesson, $user)?->status === 'approved') return 'Your assignment has already been approved.';

        return null;
    }

    /** Validation rules for handing in, by the lesson's submission type. */
    public function rules(Lesson $lesson): array
    {
        $file = ['file', 'mimes:'.LessonAssignmentSubmission::FILE_MIMES, 'max:'.LessonAssignmentSubmission::FILE_MAX_KB];

        return match ($lesson->submissionType()) {
            'text' => ['body' => ['required', 'string', 'max:20000'], 'file' => ['prohibited']],
            'file' => ['body' => ['nullable', 'string', 'max:2000'], 'file' => ['required', ...$file]],
            default => ['body' => ['nullable', 'required_without:file', 'string', 'max:20000'], 'file' => ['nullable', 'required_without:body', ...$file]],
        };
    }

    public function messages(): array
    {
        return [
            'body.required' => 'Write your answer before handing in.',
            'body.required_without' => 'Write your answer or attach a file.',
            'file.required' => 'Attach your file before handing in.',
            'file.required_without' => 'Write your answer or attach a file.',
            'file.mimes' => 'Attach a PDF, Word, PowerPoint, text or image file.',
            'file.max' => 'The file must be 10 MB or smaller.',
        ];
    }

    /** Hands in or replaces the youth's answer; it goes back for review. */
    public function submit(Lesson $lesson, User $user, ?string $body, ?UploadedFile $file): LessonAssignmentSubmission
    {
        if ($reason = $this->submitBlock($lesson, $user)) {
            throw ValidationException::withMessages(['body' => $reason]);
        }

        $submission = $this->submissionFor($lesson, $user) ?? new LessonAssignmentSubmission(['lesson_id' => $lesson->id, 'user_id' => $user->id]);
        $body = trim((string) $body);
        $submission->body = $body === '' ? null : $body;

        if ($file) {
            if ($submission->file_path) Storage::disk(LessonAssignmentSubmission::FILE_DISK)->delete($submission->file_path);
            $submission->file_path = $file->store('assignments/'.$lesson->course_id.'/'.$lesson->id, LessonAssignmentSubmission::FILE_DISK);
            $submission->file_name = mb_substr($file->getClientOriginalName(), 0, 190);
        }

        $submission->status = 'submitted';
        $submission->submitted_at = now();
        $submission->save();

        return $submission;
    }

    /** A leader's verdict; the youth gets a notification. */
    public function review(LessonAssignmentSubmission $submission, User $reviewer, string $status, ?string $feedback): void
    {
        $submission->update([
            'status' => $status,
            'feedback' => trim((string) $feedback) ?: null,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        $lesson = $submission->lesson;
        app(PlatformUpdateNotificationService::class)->notifyUsers(
            [$submission->user_id],
            $status === 'approved' ? 'Assignment approved' : 'Your assignment needs changes',
            $status === 'approved'
                ? 'Your assignment for "'.$lesson->title.'" was approved.'.($submission->feedback ? ' Feedback: '.$submission->feedback : '')
                : 'Please look at the feedback on your assignment for "'.$lesson->title.'" and hand it in again.',
            route('youth.courses.show', ['course' => $lesson->course_id, 'lesson' => $lesson->id]),
            'discipleship',
            $reviewer->id,
        );
    }

    public function download(LessonAssignmentSubmission $submission): StreamedResponse
    {
        $disk = Storage::disk(LessonAssignmentSubmission::FILE_DISK);
        abort_unless($submission->file_path && $disk->exists($submission->file_path), 404);

        return $disk->download($submission->file_path, $submission->file_name ?: basename($submission->file_path));
    }
}
