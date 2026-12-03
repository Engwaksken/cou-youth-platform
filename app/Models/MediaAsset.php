<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    public const TYPES = ['image' => 'Photos', 'audio' => 'Audio', 'video' => 'Video', 'document' => 'Documents'];

    public const CATEGORIES = [
        'sermons' => 'Sermons & talks',
        'worship' => 'Worship & music',
        'bible_study' => 'Bible study',
        'leadership' => 'Leadership',
        'missions' => 'Missions',
        'podcasts' => 'Podcasts',
        'events' => 'Events & photos',
        'other' => 'Other',
    ];

    protected $guarded = [];

    protected $casts = ['is_published' => 'boolean'];

    /** Full file address, so the mobile app and other API users can show the file. */
    protected $appends = ['url'];

    public function getUrlAttribute(): ?string
    {
        $path = trim((string) $this->path);

        return $path !== '' ? asset('storage/'.ltrim($path, '/')) : null;
    }

    public function isImage(): bool
    {
        return $this->type === 'image' || str_starts_with((string) $this->mime_type, 'image/');
    }

    /** Published items, optionally filtered by search text, type and category. */
    public function scopeLibrary(Builder $query, ?string $search = null, ?string $type = null, ?string $category = null): Builder
    {
        $search = trim((string) $search);

        return $query->where('is_published', true)
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $b) => $b
                ->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('alt_text', 'like', "%{$search}%")))
            ->when($type !== null && array_key_exists($type, self::TYPES), fn (Builder $q) => $q->where('type', $type))
            ->when($category !== null && array_key_exists($category, self::CATEGORIES), fn (Builder $q) => $q->where('category', $category));
    }

    public function categoryLabel(): ?string
    {
        return $this->category ? (self::CATEGORIES[$this->category] ?? null) : null;
    }
}
