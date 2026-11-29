<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurveyQuestion extends Model
{
    public const TYPES = [
        'single_choice' => 'Pick one',
        'multiple_choice' => 'Pick any',
        'rating' => 'Rating 1 to 5',
        'text' => 'Written answer',
    ];

    protected $fillable = ['survey_id', 'position', 'type', 'prompt', 'options', 'is_required'];

    protected $casts = ['options' => 'array', 'is_required' => 'boolean'];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(SurveyAnswer::class);
    }

    public function hasOptions(): bool
    {
        return in_array($this->type, ['single_choice', 'multiple_choice'], true);
    }
}
