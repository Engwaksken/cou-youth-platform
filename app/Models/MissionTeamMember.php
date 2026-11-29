<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MissionTeamMember extends Model
{
    public const ROLES = ['member', 'leader'];

    protected $fillable = ['mission_team_id', 'user_id', 'role', 'assigned_by'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(MissionTeam::class, 'mission_team_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
