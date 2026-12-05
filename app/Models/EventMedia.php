<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A photo or video from an event. Kept on the private disk: only attendees and staff can open it. */
class EventMedia extends Model
{
    public const DISK = 'local';
    public const IMAGE_MIMES = 'jpg,jpeg,png,webp,heic';
    public const VIDEO_MIMES = 'mp4,webm,mov,m4v';
    public const IMAGE_MAX_KB = 15360;
    public const VIDEO_MAX_KB = 204800;

    protected $table = 'event_media';

    protected $fillable = ['event_id', 'type', 'path', 'original_name', 'mime', 'size', 'caption', 'uploaded_by'];

    protected static function booted(): void
    {
        static::deleting(fn (self $media) => Storage::disk(self::DISK)->delete($media->path));
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function isVideo(): bool
    {
        return $this->type === 'video';
    }

    /** A readable download name: event title, number, original extension. */
    public function downloadName(int $index = 0): string
    {
        $ext = pathinfo((string) ($this->original_name ?: $this->path), PATHINFO_EXTENSION) ?: ($this->isVideo() ? 'mp4' : 'jpg');
        $base = \Illuminate\Support\Str::slug($this->event?->title ?: 'event').'-'.str_pad((string) ($index ?: $this->id), 3, '0', STR_PAD_LEFT);

        return $base.'.'.strtolower($ext);
    }
}
