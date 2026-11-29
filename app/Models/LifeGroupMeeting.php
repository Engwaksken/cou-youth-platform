<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class LifeGroupMeeting extends Model
{
    protected $fillable = ['life_group_id', 'held_on', 'topic', 'notes', 'recorded_by'];

    protected $casts = ['held_on' => 'date'];

    /** Store a plain Y-m-d date so the one-meeting-per-day rule compares like with like. */
    public function setHeldOnAttribute(mixed $value): void
    {
        $this->attributes['held_on'] = Carbon::parse($value)->toDateString();
    }

    public function lifeGroup(): BelongsTo
    {
        return $this->belongsTo(LifeGroup::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(LifeGroupAttendance::class);
    }
}
