<?php

namespace App\Models;

use App\Support\FontAwesome;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    protected $guarded = [];

    protected $casts = ['is_published' => 'boolean'];

    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('position');
    }

    public function enrolments()
    {
        return $this->hasMany(CourseEnrolment::class);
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
}
