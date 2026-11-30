<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurveyQuestion extends Model
{
    /** Question types, in the order the builder offers them. */
    public const TYPES = [
        'short_text' => 'Short answer',
        'text' => 'Paragraph',
        'single_choice' => 'Multiple choice',
        'multiple_choice' => 'Checkboxes',
        'dropdown' => 'Dropdown',
        'rating' => 'Linear scale (1 to 5)',
        'date' => 'Date',
    ];

    /** Types answered by picking from the question's own options. */
    public const OPTION_TYPES = ['single_choice', 'multiple_choice', 'dropdown'];

    public const MAX_OPTIONS = 50;

    protected $fillable = ['survey_id', 'position', 'type', 'prompt', 'help_text', 'options', 'is_required'];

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
        return in_array($this->type, self::OPTION_TYPES, true);
    }
}
