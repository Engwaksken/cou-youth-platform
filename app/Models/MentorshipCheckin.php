<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MentorshipCheckin extends Model
{
    public const MODES = ['in_person' => 'In person', 'phone' => 'Phone call', 'online' => 'Online', 'group' => 'Group session'];

    protected $fillable = ['mentorship_id', 'met_on', 'mode', 'notes', 'logged_by'];

    protected $casts = ['met_on' => 'date'];

    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }
}
