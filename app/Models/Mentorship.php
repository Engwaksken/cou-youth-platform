<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A one-to-one mentoring pair assigned by an administrator. */
class Mentorship extends Model
{
    public const STATUSES = ['active', 'paused', 'ended'];

    protected $fillable = ['mentor_id', 'mentee_id', 'organisation_unit_id', 'academy_track_id', 'status', 'goals', 'started_on', 'ended_on', 'assigned_by'];

    protected $casts = ['started_on' => 'date', 'ended_on' => 'date'];

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(AcademyTrack::class, 'academy_track_id');
    }

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(MentorshipCheckin::class)->latest('met_on');
    }
}
