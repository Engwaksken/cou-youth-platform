<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SocialPost extends Model
{
    protected $fillable = [
        'body', 'link_url', 'image_path', 'content_hash', 'source_type', 'source_id',
        'status', 'scheduled_at', 'published_at', 'created_by',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function targets(): HasMany
    {
        return $this->hasMany(SocialPostTarget::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Same words and link (ignoring case and spacing) give the same hash. */
    public static function hashFor(string $body, ?string $link): string
    {
        $normalised = Str::of($body)->lower()->squish()->toString().'|'.rtrim(strtolower(trim((string) $link)), '/');

        return sha1($normalised);
    }

    /** Full public address of the attached picture; platforms fetch it themselves. */
    public function imageUrl(): ?string
    {
        return $this->image_path ? url('storage/'.$this->image_path) : null;
    }

    /** Work out the post's overall status from its targets. */
    public function refreshStatus(): void
    {
        $statuses = $this->targets()->pluck('status');

        if ($statuses->isEmpty()) {
            return;
        }

        $published = $statuses->filter(fn ($s) => $s === 'published')->count();
        $waiting = $statuses->filter(fn ($s) => in_array($s, ['queued', 'publishing'], true))->count();

        $status = match (true) {
            $published === $statuses->count() => 'published',
            $waiting > 0 && $this->status === 'scheduled' => 'scheduled',
            $waiting > 0 => 'publishing',
            $published > 0 => 'partial',
            default => 'failed',
        };

        $this->forceFill([
            'status' => $status,
            'published_at' => $published > 0 ? ($this->published_at ?? now()) : null,
        ])->save();
    }
}
