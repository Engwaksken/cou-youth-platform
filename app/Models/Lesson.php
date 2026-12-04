<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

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
        'available_from' => 'datetime',
        'available_until' => 'datetime',
    ];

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

    /** upcoming, open or closed for the given moment. */
    public function availability(?Carbon $at = null): string
    {
        $at ??= now();
        if ($this->available_from && $at->lt($this->available_from)) return 'upcoming';
        if ($this->available_until && $at->gt($this->available_until)) return 'closed';

        return 'open';
    }

    public function isOpen(?Carbon $at = null): bool
    {
        return $this->availability($at) === 'open';
    }

    public function periodLabel(): ?string
    {
        $format = fn (Carbon $date) => $date->format('j M Y, g:i a');

        return match (true) {
            $this->available_from && $this->available_until => $format($this->available_from).' – '.$format($this->available_until),
            (bool) $this->available_from => 'Opens '.$format($this->available_from),
            (bool) $this->available_until => 'Open until '.$format($this->available_until),
            default => null,
        };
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
