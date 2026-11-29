<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message a member sends from the portal: to the youth team, a church, an event contact or another member. */
class MemberMessage extends Model
{
    protected $fillable = [
        'sender_id', 'recipient_type', 'recipient_user_id', 'recipient_ref_id', 'recipient_label',
        'recipient_email', 'reply_to_id', 'subject', 'body', 'emailed_at', 'read_at',
    ];

    protected $casts = [
        'emailed_at' => 'datetime',
        'read_at' => 'datetime',
        'sender_deleted_at' => 'datetime',
        'recipient_deleted_at' => 'datetime',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function scopeInboxOf(Builder $query, User $user): Builder
    {
        return $query->where('recipient_user_id', $user->id)->whereNull('recipient_deleted_at');
    }

    public function scopeSentBy(Builder $query, User $user): Builder
    {
        return $query->where('sender_id', $user->id)->whereNull('sender_deleted_at');
    }

    /** The member can open this message: they sent it or it was sent to them, and they haven't deleted it. */
    public function isVisibleTo(User $user): bool
    {
        return ((int) $this->sender_id === (int) $user->id && $this->sender_deleted_at === null)
            || ((int) $this->recipient_user_id === (int) $user->id && $this->recipient_deleted_at === null);
    }
}
