<?php

namespace App\Models;

use App\Support\FontAwesome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Course extends Model
{
    protected $guarded = [];

    /** Full picture addresses for the app; image_path/banner_path are storage paths. */
    protected $appends = ['image_url', 'banner_url'];

    protected $casts = [
        'is_published' => 'boolean',
        'available_from' => 'datetime',
        'available_until' => 'datetime',
        'pass_mark' => 'integer',
    ];

    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('position');
    }

    public function enrolments()
    {
        return $this->hasMany(CourseEnrolment::class);
    }

    public function quizzes()
    {
        return $this->hasMany(CourseQuiz::class);
    }

    /** Full Font Awesome classes for the icon chosen in the admin. */
    public function iconClasses(string $default = 'fa-book-bible'): string
    {
        return FontAwesome::classes($this->icon_class, $default);
    }

    /** Whether the admin chose a picture rather than an icon, and uploaded one. */
    public function showsImage(): bool
    {
        return ($this->visual_type ?? 'icon') === 'image' && filled($this->image_path);
    }

    public function getImageUrlAttribute(): ?string
    {
        return \App\Support\PublicFile::url($this->image_path);
    }

    public function getBannerUrlAttribute(): ?string
    {
        return \App\Support\PublicFile::url($this->banner_path);
    }

    /** upcoming (before Opens on), open, or closed (after Closes on). */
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

    /** The message shown when lessons cannot be worked on right now, else null. */
    public function lockedMessage(): ?string
    {
        return match ($this->availability()) {
            'upcoming' => 'This course opens on '.$this->available_from->format('j M Y, g:i a').'.',
            'closed' => 'This course closed on '.$this->available_until->format('j M Y, g:i a').'.',
            default => null,
        };
    }

    public function passMark(): int
    {
        return (int) ($this->pass_mark ?: 70);
    }
}
