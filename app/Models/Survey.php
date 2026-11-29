<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Survey extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'open' => 'Open', 'closed' => 'Closed'];

    public const AUDIENCES = ['all' => 'Everyone', 'teen' => 'Teens', 'youth' => 'Youth', 'young_adult' => 'Young adults'];

    /** Anonymous results stay hidden until this many people respond, so no one can be singled out. */
    public const ANONYMITY_THRESHOLD = 3;

    protected $fillable = ['organisation_unit_id', 'title', 'description', 'status', 'audience_age_category', 'is_anonymous', 'opens_at', 'closes_at', 'created_by'];

    protected $casts = ['is_anonymous' => 'boolean', 'opens_at' => 'datetime', 'closes_at' => 'datetime'];

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(SurveyQuestion::class)->orderBy('position');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(SurveyResponse::class);
    }

    /** Open now: status open and inside the optional date window. */
    public function scopeOpenNow(Builder $query): Builder
    {
        return $query->where('status', 'open')
            ->where(fn (Builder $q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', now()));
    }

    public function isOpenNow(): bool
    {
        return $this->status === 'open'
            && ($this->opens_at === null || $this->opens_at->lte(now()))
            && ($this->closes_at === null || $this->closes_at->gt(now()));
    }

    public function respondentHash(User $user): string
    {
        return hash_hmac('sha256', $this->id.'|'.$user->id, (string) config('app.key'));
    }

    public function hasResponseFrom(User $user): bool
    {
        return $this->responses()->where('respondent_hash', $this->respondentHash($user))->exists();
    }
}
