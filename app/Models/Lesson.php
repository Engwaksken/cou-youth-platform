<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lesson extends Model
{
    /** Media an admin can attach: an uploaded file of one kind, or a link. */
    public const MEDIA_TYPES = [
        'video' => ['label' => 'Video file', 'icon' => 'fa-file-video', 'mimes' => 'mp4,webm,mov,m4v', 'accept' => 'video/mp4,video/webm,video/quicktime,.m4v', 'max_kb' => 204800],
        'audio' => ['label' => 'Audio file', 'icon' => 'fa-file-audio', 'mimes' => 'mp3,m4a,wav,ogg,aac', 'accept' => 'audio/*', 'max_kb' => 51200],
        'pdf' => ['label' => 'PDF document', 'icon' => 'fa-file-pdf', 'mimes' => 'pdf', 'accept' => 'application/pdf', 'max_kb' => 20480],
        'document' => ['label' => 'Word / PowerPoint / Excel', 'icon' => 'fa-file-word', 'mimes' => 'doc,docx,ppt,pptx,xls,xlsx,odt,odp', 'accept' => '.doc,.docx,.ppt,.pptx,.xls,.xlsx,.odt,.odp', 'max_kb' => 20480],
        'image' => ['label' => 'Image', 'icon' => 'fa-file-image', 'mimes' => 'jpg,jpeg,png,webp,gif', 'accept' => 'image/png,image/jpeg,image/webp,image/gif', 'max_kb' => 8192],
        'url' => ['label' => 'Link (YouTube, website…)', 'icon' => 'fa-link', 'mimes' => null, 'accept' => null, 'max_kb' => null],
    ];

    public const MEDIA_DISK = 'local';

    protected $guarded = [];

    protected $casts = [
        'is_published' => 'boolean',
        'duration_minutes' => 'integer',
        'assignment_required' => 'boolean',
    ];

    /** How youth hand in a lesson assignment. */
    public const SUBMISSION_TYPES = [
        'text' => 'Written answer',
        'file' => 'File upload',
        'either' => 'Written answer or file',
    ];

    public function hasAssignment(): bool
    {
        return trim((string) $this->assignment_instructions) !== '';
    }

    public function submissionType(): string
    {
        return array_key_exists((string) $this->assignment_submission, self::SUBMISSION_TYPES) ? $this->assignment_submission : 'either';
    }

    public function assignmentSubmissions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LessonAssignmentSubmission::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function hasFile(): bool
    {
        return $this->media_type && $this->media_type !== 'url' && $this->media_path;
    }

    public function hasMedia(): bool
    {
        return $this->hasFile() || ($this->media_url && (! $this->media_type || $this->media_type === 'url'));
    }

    /** Lesson length choices, in minutes. */
    public const DURATIONS = [15, 30, 45, 60, 90, 120, 180];

    /**
     * The recommended lesson structure, in reading order: field => [heading, admin hint, list?].
     * List fields hold one item per line.
     */
    public const SECTIONS = [
        'introduction' => ['Introduction', '100–150 words that set the scene.', false],
        'objectives' => ['Learning objectives', '3–5 objectives, one per line.', true],
        'body' => ['Lesson', 'Main teaching, 500–1,000 words.', false],
        'bible_references' => ['Bible references', '2–5 passages, one per line, e.g. John 3:16-18.', true],
        'practical_activity' => ['Practical activity', 'An individual or group exercise.', false],
        'reflection_questions' => ['Reflection questions', '3–5 questions, one per line.', true],
        'memory_verse' => ['Memory verse', 'One Bible verse, with its reference.', false],
        'closing_prayer' => ['Closing prayer', 'A short prayer on the lesson topic.', false],
    ];

    public static function durationLabelFor(?int $minutes): ?string
    {
        if (! $minutes) return null;
        if ($minutes < 120) return $minutes.' mins';
        $hours = $minutes / 60;

        return (floor($hours) == $hours ? (int) $hours : rtrim(rtrim(number_format($hours, 1), '0'), '.')).' hours';
    }

    public function durationLabel(): ?string
    {
        return self::durationLabelFor($this->duration_minutes ? (int) $this->duration_minutes : null);
    }

    /** @return list<string> the non-empty lines of a list section */
    public function lines(string $field): array
    {
        return array_values(array_filter(array_map(
            fn ($line) => trim(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $line)),
            preg_split('/\R/u', (string) $this->{$field}) ?: []
        ), fn ($line) => $line !== ''));
    }

    /** The structured sections that have content, for the youth lesson view and the API. */
    public function filledSections(): array
    {
        $sections = [];
        foreach (self::SECTIONS as $field => [$heading, , $isList]) {
            if (trim((string) $this->{$field}) === '') continue;
            $sections[] = ['key' => $field, 'heading' => $heading, 'type' => $isList ? 'list' : 'text', 'items' => $isList ? $this->lines($field) : null, 'text' => $isList ? null : trim((string) $this->{$field})];
        }

        return $sections;
    }

    public function quiz(): HasOne
    {
        return $this->hasOne(CourseQuiz::class)->where('is_published', true)->orderByDesc('id');
    }

    /** A YouTube or Vimeo link as an embeddable player address, else null. */
    public function embedUrl(): ?string
    {
        $url = (string) $this->media_url;
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }
}
