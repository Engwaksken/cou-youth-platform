<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A story (published publicly once approved) or a report (internal, for
 * coordinators) submitted by a mission team member.
 */
class MissionUpdate extends Model
{
    public const KINDS = ['story', 'report'];

    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $fillable = [
        'mission_team_id', 'user_id', 'kind', 'title', 'body', 'people_reached',
        'status', 'reviewed_by', 'reviewed_at', 'review_notes',
    ];

    protected $casts = ['reviewed_at' => 'datetime', 'people_reached' => 'integer'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(MissionTeam::class, 'mission_team_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
