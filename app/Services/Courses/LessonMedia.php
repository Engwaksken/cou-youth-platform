<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Models\Lesson;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lesson files live on the private disk, so only enrolled youth (and admins)
 * can open them, through a route that checks first.
 */
final class LessonMedia
{
    /** Validation rules for one lesson's fields under $prefix ('' or 'lessons.3'). */
    public function rules(string $prefix, ?string $mediaType, bool $fileRequired): array
    {
        $key = fn (string $field) => $prefix === '' ? $field : $prefix.'.'.$field;
        $type = Lesson::MEDIA_TYPES[$mediaType ?? ''] ?? null;

        $fileRules = ['nullable'];
        if ($type && $type['mimes']) {
            // Lesson pictures of any size are accepted and compressed when stored.
            $maxKb = $mediaType === 'image' ? \App\Support\ImageCompressor::UPLOAD_MAX_KB : $type['max_kb'];
            $fileRules = [$fileRequired ? 'required' : 'nullable', 'file', 'mimes:'.$type['mimes'], 'max:'.$maxKb];
        }

        $sections = [];
        foreach (array_keys(Lesson::SECTIONS) as $field) {
            $sections[$key($field)] = ['nullable', 'string', 'max:20000'];
        }

        return [
            $key('title') => ['required', 'string', 'max:190'],
            ...$sections,
            $key('position') => ['nullable', 'integer', 'min:1'],
            $key('duration_minutes') => ['nullable', 'integer', 'in:'.implode(',', Lesson::DURATIONS)],
            $key('media_type') => ['nullable', 'in:'.implode(',', array_keys(Lesson::MEDIA_TYPES))],
            $key('media_url') => [$mediaType === 'url' ? 'required' : 'nullable', 'url:http,https', 'max:2048'],
            $key('media_file') => $fileRules,
            $key('is_published') => ['sometimes', 'boolean'],
            $key('assignment_instructions') => ['nullable', 'string', 'max:5000'],
            $key('assignment_submission') => ['nullable', 'in:'.implode(',', array_keys(Lesson::SUBMISSION_TYPES))],
            $key('assignment_required') => ['sometimes', 'boolean'],
            ...app(LessonQuizBuilder::class)->rules($prefix),
        ];
    }

    /** Friendly field names, e.g. "lesson 2 title", for error messages. */
    public function attributeNames(string $prefix, string $label): array
    {
        $names = ['assignment_instructions' => 'assignment instructions', 'assignment_submission' => 'assignment hand-in type', 'title' => 'title', 'position' => 'position', 'duration_minutes' => 'duration', 'media_type' => 'media type', 'media_url' => 'link', 'media_file' => 'file'];
        foreach (Lesson::SECTIONS as $field => [$heading]) {
            $names[$field] = mb_strtolower($heading);
        }

        return collect($names)->mapWithKeys(fn ($name, $field) => [($prefix === '' ? $field : $prefix.'.'.$field) => trim($label.' '.$name)])->all();
    }

    public function messages(): array
    {
        return [
            'lessons.*.media_file.required' => 'Choose a file to upload for this media type.',
            'media_file.required' => 'Choose a file to upload for this media type.',
            'lessons.*.media_url.required' => 'Enter the link for this lesson.',
            'media_url.required' => 'Enter the link for this lesson.',
        ];
    }

    /**
     * Turns validated input into lesson columns, storing a new file if one came.
     *
     * @param  array<string, mixed>  $row
     */
    public function attributes(array $row, ?UploadedFile $file, ?Lesson $lesson = null, ?int $courseId = null): array
    {
        $type = $row['media_type'] ?? null;
        $type = $type === '' ? null : $type;

        $attributes = [
            'title' => $row['title'],
            ...collect(array_keys(Lesson::SECTIONS))->mapWithKeys(fn ($field) => [$field => $row[$field] ?? null])->all(),
            'duration_minutes' => $row['duration_minutes'] ?? null,
            'media_type' => $type,
            'media_url' => $type === 'url' ? ($row['media_url'] ?? null) : null,
            'is_published' => filter_var($row['is_published'] ?? false, FILTER_VALIDATE_BOOL),
        ];
        // An assignment exists only when it has instructions.
        $instructions = trim((string) ($row['assignment_instructions'] ?? ''));
        $attributes['assignment_instructions'] = $instructions === '' ? null : $instructions;
        $attributes['assignment_submission'] = $instructions === '' ? null : ($row['assignment_submission'] ?? null ?: 'either');
        $attributes['assignment_required'] = $instructions !== '' && filter_var($row['assignment_required'] ?? false, FILTER_VALIDATE_BOOL);

        $keepsFile = $lesson && $lesson->media_path && $type === $lesson->media_type && ! $file;
        if (! $keepsFile && $lesson?->media_path) {
            $this->delete($lesson);
        }

        if ($file && $type && $type !== 'url') {
            $folder = 'lessons/'.($lesson?->course_id ?? $courseId ?? 'shared');
            $attributes['media_path'] = $type === 'image'
                ? \App\Support\ImageCompressor::store($file, $folder, Lesson::MEDIA_DISK, (int) Lesson::MEDIA_TYPES['image']['max_kb'])
                : $file->store($folder, Lesson::MEDIA_DISK);
            $attributes['media_name'] = mb_substr($file->getClientOriginalName(), 0, 190);
        } elseif (! $keepsFile) {
            $attributes['media_path'] = null;
            $attributes['media_name'] = null;
        }

        return $attributes;
    }

    public function delete(Lesson $lesson): void
    {
        if ($lesson->media_path) {
            Storage::disk(Lesson::MEDIA_DISK)->delete($lesson->media_path);
        }
    }

    /** Video, audio, PDF and images open in the page; other documents download. */
    public function respond(Lesson $lesson): BinaryFileResponse
    {
        $disk = Storage::disk(Lesson::MEDIA_DISK);
        abort_unless($lesson->media_path && $disk->exists($lesson->media_path), 404);

        $path = $disk->path($lesson->media_path);
        $name = $lesson->media_name ?: basename($lesson->media_path);
        $headers = ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff'];

        if (in_array($lesson->media_type, ['video', 'audio', 'pdf', 'image'], true)) {
            return response()->file($path, $headers + ['Content-Disposition' => 'inline; filename="'.addcslashes(\Illuminate\Support\Str::ascii($name), '"\\').'"']);
        }

        return response()->download($path, $name, $headers);
    }
}
