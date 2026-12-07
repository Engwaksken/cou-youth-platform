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
        'requires_payment' => 'boolean',
        'tuition_amount' => 'decimal:2',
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

    public function department()
    {
        return $this->belongsTo(CourseDepartment::class, 'course_department_id');
    }

    /** Users who teach this course. A user with the Tutor role manages only their courses. */
    public function tutors()
    {
        return $this->belongsToMany(User::class, 'course_tutors')->withTimestamps()->orderBy('name');
    }

    /** The department and tutors as learners see them: names and photos, no contact details. */
    public function teachingJson(): array
    {
        $this->loadMissing(['department:id,name', 'tutors:id,name,profile_photo']);

        return [
            'department' => $this->department ? ['id' => $this->department->id, 'name' => $this->department->name] : null,
            'tutors' => $this->tutors->map(fn (User $tutor) => ['id' => $tutor->id, 'name' => $tutor->name, 'photo_url' => $tutor->photoUrl()])->values()->all(),
        ];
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

    /** Whether learners must pay tuition before their certificate is issued. */
    public function requiresTuition(): bool
    {
        return (bool) $this->requires_payment && (float) $this->tuition_amount > 0;
    }

    public function tuitionCurrency(): string
    {
        return strtoupper((string) ($this->tuition_currency ?: 'UGX'));
    }

    /** "UGX 50,000", or "Free". */
    public function tuitionLabel(): string
    {
        return $this->requiresTuition()
            ? $this->tuitionCurrency().' '.number_format((float) $this->tuition_amount)
            : 'Free';
    }

    public function passMark(): int
    {
        return (int) ($this->pass_mark ?: 70);
    }
}
