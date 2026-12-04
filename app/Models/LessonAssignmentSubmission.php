<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A youth's answer to a lesson assignment, and the reviewer's verdict. */
class LessonAssignmentSubmission extends Model
{
    public const STATUSES = [
        'submitted' => 'Waiting for review',
        'approved' => 'Approved',
        'needs_changes' => 'Needs changes',
    ];

    public const FILE_DISK = 'local';

    public const FILE_MIMES = 'pdf,doc,docx,ppt,pptx,txt,jpg,jpeg,png,webp';

    public const FILE_MAX_KB = 10240;

    protected $guarded = [];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'approved' => 'badge-success',
            'needs_changes' => 'badge-danger',
            default => 'badge-warning',
        };
    }

    public function toApi(): array
    {
        return [
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'body' => $this->body,
            'file_name' => $this->file_name,
            'feedback' => $this->feedback,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
        ];
    }
}
