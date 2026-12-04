<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A quiz (practice, for one lesson or the whole course) or a final exam.
 * A final exam opens once every lesson is done; passing it earns the certificate.
 */
class CourseQuiz extends Model
{
    public const KINDS = ['quiz' => 'Quiz', 'exam' => 'Final exam'];

    protected $guarded = [];

    protected $casts = [
        'is_published' => 'boolean',
        'time_limit_minutes' => 'integer',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }

    public function questions()
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    public function attempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function isExam(): bool
    {
        return $this->kind === 'exam';
    }

    public function scopeExams($query)
    {
        return $query->where('kind', 'exam');
    }

    public function scopePracticeQuizzes($query)
    {
        return $query->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', 'exam'));
    }
}
