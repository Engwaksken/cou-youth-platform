<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPostTarget extends Model
{
    /**
     * Statuses that mean the message is, or may already be, on the account.
     * "unknown" is a send whose outcome was lost (e.g. a timeout): never resent automatically.
     */
    public const OCCUPIED_STATUSES = ['queued', 'publishing', 'published', 'unknown'];

    protected $fillable = [
        'social_post_id', 'social_account_id', 'status', 'external_id', 'external_url',
        'error', 'attempts', 'published_at',
    ];

    protected $casts = ['published_at' => 'datetime'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }
}
