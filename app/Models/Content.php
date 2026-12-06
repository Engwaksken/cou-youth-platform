<?php

namespace App\Models;

use App\Support\PublicFile;
use App\Support\VideoEmbed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Content extends Model
{
    protected $fillable = ['type', 'organisation_unit_id', 'title', 'slug', 'summary', 'body', 'featured_image', 'video_path', 'file_path', 'external_url', 'action_url', 'action_label', 'target_age_categories', 'is_official', 'status', 'created_by', 'approved_by', 'published_at', 'talent_area'];

    /** Talent pages in the youth menu; Talent content can be filed under one of them. */
    public const TALENT_AREAS = [
        'music' => 'Music',
        'sports' => 'Sports',
        'arts' => 'Arts',
        'media' => 'Media',
        'other' => 'Other talents',
    ];

    /** Uploads accepted for content media, on the public disk. */
    public const MEDIA_DISK = 'public';
    public const IMAGE_MIMES = 'jpg,jpeg,png,webp,gif';
    public const IMAGE_ACCEPT = 'image/png,image/jpeg,image/webp,image/gif';
    /** Stored size limit; bigger photos are compressed down to it (see ImageCompressor). */
    public const IMAGE_MAX_KB = 8192;
    public const VIDEO_MIMES = 'mp4,webm,mov,m4v';
    public const VIDEO_ACCEPT = 'video/mp4,video/webm,video/quicktime,.m4v';
    public const VIDEO_MAX_KB = 204800;

    protected $casts = ['target_age_categories' => 'array', 'is_official' => 'boolean', 'published_at' => 'datetime'];

    /** Media addresses for API clients (the mobile app), next to the stored paths. */
    protected $appends = ['image_url', 'video_url', 'embed_url', 'action_link'];

    /** Button text suggestions for the action link; the first fitting one is the default. */
    public const ACTION_LABELS = ['Apply now', 'Register', 'Learn more', 'Sign up', 'Donate', 'Visit website', 'Read more', 'Watch'];

    protected static function booted(): void
    {
        static::deleting(function (Content $content): void {
            foreach (['featured_image', 'video_path'] as $column) {
                if ($content->{$column}) {
                    Storage::disk(self::MEDIA_DISK)->delete($content->{$column});
                }
            }
        });
    }

    /** Published and not scheduled for later: what the public may see right now. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function organisationUnit()
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    public function comments()
    {
        return $this->hasMany(ContentComment::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        return PublicFile::url($this->featured_image);
    }

    public function getVideoUrlAttribute(): ?string
    {
        return PublicFile::url($this->video_path);
    }

    /** The link as a YouTube/Vimeo player address, when it is one. */
    public function getEmbedUrlAttribute(): ?string
    {
        return VideoEmbed::url($this->safeExternalUrl());
    }

    /** Picture for cards: the uploaded image, else the YouTube still of the linked video. */
    public function thumbnailUrl(): ?string
    {
        return $this->image_url ?: VideoEmbed::thumbnail($this->safeExternalUrl());
    }

    public function hasVideo(): bool
    {
        return (bool) $this->video_path || (bool) $this->embed_url;
    }

    /** Rough reading time of the body, in whole minutes (at least 1). */
    public function readingMinutes(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags((string) $this->body)) / 200));
    }

    /** The body as paragraphs: blank lines split paragraphs, single line breaks are kept. */
    public function bodyParagraphs(): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $this->body));

        return $text === '' ? [] : array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $text))));
    }

    public function typeLabel(): string
    {
        return ucwords(str_replace('_', ' ', (string) ($this->type ?: 'story')));
    }

    /** The external link, only when it is a plain http(s) address safe to put in an href. */
    public function safeExternalUrl(): ?string
    {
        return self::safeUrl($this->external_url);
    }

    /** The action link, only when it is a plain http(s) address. */
    public function safeActionUrl(): ?string
    {
        return self::safeUrl($this->action_url);
    }

    /** Button text for the action link: the admin's own, else one that suits the post type. */
    public function actionLabel(): string
    {
        $label = trim((string) $this->action_label);
        if ($label !== '') {
            return $label;
        }

        return match ($this->type) {
            'opportunity', 'scholarship', 'career', 'skills', 'entrepreneurship' => 'Apply now',
            'volunteering', 'mission', 'community_transformation', 'advocacy' => 'Sign up',
            default => 'Learn more',
        };
    }

    /** {url, label} for the app, or null when the post has no action link. */
    public function getActionLinkAttribute(): ?array
    {
        $url = $this->safeActionUrl();

        return $url ? ['url' => $url, 'label' => $this->actionLabel()] : null;
    }

    private static function safeUrl(?string $value): ?string
    {
        $url = trim((string) $value);
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }

    /** Short label of the media a post carries, for lists. */
    public function mediaKinds(): array
    {
        return array_keys(array_filter([
            'image' => (bool) $this->featured_image,
            'video' => $this->hasVideo(),
            'link' => $this->safeExternalUrl() !== null && ! $this->embed_url,
        ]));
    }
}
