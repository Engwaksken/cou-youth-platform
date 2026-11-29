<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LifeGroupAttendance extends Model
{
    public const STATUSES = ['present', 'absent', 'excused'];

    protected $fillable = ['life_group_meeting_id', 'user_id', 'status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
