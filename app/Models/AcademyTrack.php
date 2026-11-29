<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A leadership academy pathway: an ordered set of courses ending in a signed-off certificate. */
class AcademyTrack extends Model
{
    public const LEVELS = ['foundation' => 'Foundation', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced'];

    protected $fillable = ['organisation_unit_id', 'title', 'description', 'level', 'is_published', 'created_by'];

    protected $casts = ['is_published' => 'boolean'];

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'academy_track_courses')
            ->withPivot('position')
            ->withTimestamps()
            ->orderBy('academy_track_courses.position');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(AcademyCertification::class);
    }

    public function levelLabel(): string
    {
        return self::LEVELS[$this->level] ?? ucfirst((string) $this->level);
    }
}
