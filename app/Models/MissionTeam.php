<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MissionTeam extends Model
{
    public const STATUSES = ['forming', 'active', 'completed', 'archived'];

    /** Statuses shown on public pages; archived teams are hidden. */
    public const PUBLIC_STATUSES = ['forming', 'active', 'completed'];

    protected $fillable = [
        'organisation_unit_id', 'event_id', 'name', 'description', 'prayer_points', 'location',
        'starts_on', 'ends_on', 'status', 'coordinator_id', 'created_by',
    ];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->whereIn('status', self::PUBLIC_STATUSES);
    }

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(MissionTeamMember::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(MissionUpdate::class);
    }

    public function approvedStories(): HasMany
    {
        return $this->updates()->where('kind', 'story')->where('status', 'approved')->latest('reviewed_at');
    }

    public function hasMember(?User $user): bool
    {
        return $user !== null && $this->members()->where('user_id', $user->id)->exists();
    }
}
