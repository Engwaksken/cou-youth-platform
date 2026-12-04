<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SocialAccount extends Model
{
    /**
     * Supported platforms. "publish" means the platform can post through its API;
     * the others (no general posting API) are profile links only.
     *
     * @var array<string, array{label: string, icon: string, publish: bool}>
     */
    public const PLATFORMS = [
        'facebook' => ['label' => 'Facebook Page', 'icon' => 'fab fa-facebook', 'publish' => true],
        'instagram' => ['label' => 'Instagram (Business)', 'icon' => 'fab fa-instagram', 'publish' => true],
        'x' => ['label' => 'X (Twitter)', 'icon' => 'fab fa-x-twitter', 'publish' => true],
        'linkedin' => ['label' => 'LinkedIn Page', 'icon' => 'fab fa-linkedin', 'publish' => true],
        'telegram' => ['label' => 'Telegram channel', 'icon' => 'fab fa-telegram', 'publish' => true],
        'youtube' => ['label' => 'YouTube', 'icon' => 'fab fa-youtube', 'publish' => false],
        'tiktok' => ['label' => 'TikTok', 'icon' => 'fab fa-tiktok', 'publish' => false],
        'whatsapp' => ['label' => 'WhatsApp channel', 'icon' => 'fab fa-whatsapp', 'publish' => false],
        'threads' => ['label' => 'Threads', 'icon' => 'fab fa-threads', 'publish' => false],
    ];

    public const FOOTER_CACHE_KEY = 'social_accounts_footer';

    protected $fillable = [
        'platform', 'name', 'handle', 'profile_url', 'credentials', 'settings',
        'is_active', 'show_in_footer', 'sort_order', 'verified_at', 'last_error', 'created_by',
    ];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'settings' => 'array',
        'is_active' => 'boolean',
        'show_in_footer' => 'boolean',
        'verified_at' => 'datetime',
    ];

    protected $hidden = ['credentials'];

    protected static function booted(): void
    {
        $forget = static fn () => Cache::forget(self::FOOTER_CACHE_KEY);
        static::saved($forget);
        static::deleted($forget);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(SocialPostTarget::class);
    }

    public function scopePublishable(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereIn('platform', self::publishingPlatforms());
    }

    /** @return list<string> */
    public static function publishingPlatforms(): array
    {
        return array_keys(array_filter(self::PLATFORMS, fn (array $p): bool => $p['publish']));
    }

    public function canPublish(): bool
    {
        return (bool) (self::PLATFORMS[$this->platform]['publish'] ?? false);
    }

    public function label(): string
    {
        return self::PLATFORMS[$this->platform]['label'] ?? ucfirst((string) $this->platform);
    }

    public function icon(): string
    {
        return self::PLATFORMS[$this->platform]['icon'] ?? 'fas fa-share-nodes';
    }

    public function hasCredentials(): bool
    {
        return is_array($this->credentials) && array_filter($this->credentials) !== [];
    }

    /** Active handles to show as icons in the public footer. */
    public static function footerLinks(): Collection
    {
        try {
            if (! Schema::hasTable('social_accounts')) {
                return collect();
            }

            return Cache::remember(self::FOOTER_CACHE_KEY, now()->addHour(), fn () => self::query()
                ->where('is_active', true)
                ->where('show_in_footer', true)
                ->whereNotNull('profile_url')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'platform', 'name', 'handle', 'profile_url']));
        } catch (Throwable) {
            return collect();
        }
    }
}
