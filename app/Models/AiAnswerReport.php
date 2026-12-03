<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Youth Assistant answer a member reported from the app. */
class AiAnswerReport extends Model
{
    public const REASONS = [
        'offensive' => 'Offensive or hurtful',
        'unsafe' => 'Unsafe or harmful advice',
        'inaccurate' => 'Wrong or misleading',
        'other' => 'Something else',
    ];

    protected $fillable = ['user_id', 'question', 'answer', 'reason', 'details', 'status', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? ucfirst($this->reason);
    }
}
