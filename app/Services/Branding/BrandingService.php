<?php

declare(strict_types=1);

namespace App\Services\Branding;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

final class BrandingService
{
    public function data(): array
    {
        $appearance = app(AppearanceService::class)->data();

        // Names come from Admin > Settings > Branding; config/branding.php is only the fallback.
        $name = $this->setting('system_name') ?? (string) config('branding.name');
        $shortName = $this->setting('short_name')
            ?? $this->setting('system_name')
            ?? (string) config('branding.short_name');

        return [
            'name' => $name,
            'short_name' => $shortName,
            'tagline' => $this->setting('tagline') ?? (string) config('branding.tagline'),
            'primary_color' => $appearance['primary_color'],
            'secondary_color' => $appearance['secondary_color'],
            'accent_color' => $appearance['accent_color'],
            'background_color' => $appearance['background_color'],
            'support_email' => config('branding.support_email'),
            'logo_url' => $this->logoUrl(),
            'favicon_url' => $this->faviconUrl(),
            'app_icon_url' => $this->appIconUrl(),
            'app_links' => $this->appLinks(),
            'show_name' => self::shown('show_brand_name'),
            'show_logo' => self::shown('show_brand_logo'),
        ];
    }

    /**
     * Whether the website header and footer show the system name or logo. Set in
     * Admin > Settings > Branding; both are shown until an admin turns them off.
     */
    public static function shown(string $key): bool
    {
        $value = SiteSetting::get($key);

        return $value === null || $value === '' || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function setting(string $key): ?string
    {
        $value = trim((string) SiteSetting::get($key, ''));

        return $value !== '' ? $value : null;
    }

    public function faviconUrl(): ?string
    {
        $path = $this->faviconPath();

        return $path ? route('pwa.favicon', ['v' => substr(sha1($path), 0, 10)]) : null;
    }

    /** Path of the uploaded favicon on the public disk, or null. */
    public function faviconPath(): ?string
    {
        $path = trim((string) SiteSetting::get('favicon', ''));

        return $path !== '' && Storage::disk('public')->exists($path) ? $path : null;
    }

    public function appIconUrl(): ?string
    {
        $path = $this->appIconPath();

        return $path ? route('pwa.app-icon', ['v' => substr(sha1($path), 0, 10)]) : null;
    }

    /**
     * The image installed apps use as their icon (web app and mobile app builds).
     * The favicon is drawn for small square spaces, so it wins when it is an SVG or
     * a PNG/WebP of at least 192 px; otherwise the logo is used.
     */
    public function appIconPath(): ?string
    {
        $favicon = $this->faviconPath();
        if ($favicon !== null && $this->usableAsIcon($favicon)) {
            return $favicon;
        }

        return $this->logoPath();
    }

    private function usableAsIcon(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'svg') {
            return true;
        }
        if (! in_array($extension, ['png', 'webp'], true)) {
            return false; // .ico files are too small for app icons.
        }
        $size = @getimagesize(Storage::disk('public')->path($path));

        return is_array($size) && min($size[0], $size[1]) >= 192;
    }

    /**
     * Store links for the mobile app, set in Admin > Settings > Mobile App. When no Google
     * Play link is saved, one is built from the Android package name.
     *
     * @return array{package_name: ?string, play_store: ?string, app_store: ?string}
     */
    public function appLinks(): array
    {
        $package = trim((string) SiteSetting::get('android_package_name', ''));
        $play = trim((string) SiteSetting::get('play_store_url', ''));
        $apple = trim((string) SiteSetting::get('app_store_url', ''));

        if ($play === '' && $package !== '') {
            $play = 'https://play.google.com/store/apps/details?id='.rawurlencode($package);
        }

        return [
            'package_name' => $package !== '' ? $package : null,
            'play_store' => $play !== '' ? $play : null,
            'app_store' => $apple !== '' ? $apple : null,
        ];
    }

    /**
     * The logo is served through the app (like the favicon), so it loads even when the
     * public/storage link is missing or APP_URL names another host. The version keeps
     * browsers from showing an old logo after a new one is uploaded.
     */
    public function logoUrl(): ?string
    {
        $path = $this->logoPath();

        return $path ? route('pwa.logo', ['v' => substr(sha1($path), 0, 10)]) : null;
    }

    /** Path of the Church of Uganda logo uploaded in Settings, or null when there is none. */
    public function couLogoPath(): ?string
    {
        $path = trim((string) $this->setting('cou_logo'));
        if ($path === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Facades\Storage::disk('public')->exists($path) ? $path : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Path of the logo on the public disk, or null when there is none. */
    public function logoPath(): ?string
    {
        // Only the path is cached. Entries cached before held a full URL: keep the storage path.
        $path = Cache::remember('platform_branding_logo_path', now()->addMinutes(10), fn (): ?string => $this->findLogo());

        return is_string($path) && $path !== '' ? $path : null;
    }

    private function findLogo(): ?string
    {
        return (function (): ?string {
            $disk = Storage::disk('public');

            // The logo uploaded in Admin > Settings wins over anything else in storage.
            $uploaded = trim((string) SiteSetting::get('logo', ''));
            if ($uploaded !== '' && $disk->exists($uploaded)) {
                return $uploaded;
            }

            $configured = trim((string) config('branding.logo_path', ''));

            if ($configured !== '' && $disk->exists($configured)) {
                return $configured;
            }

            $preferred = [
                'branding/logo.png',
                'branding/logo.jpg',
                'branding/logo.jpeg',
                'branding/logo.webp',
                'branding/logo.svg',
                'system/logo.png',
                'system/logo.jpg',
                'system/logo.jpeg',
                'system/logo.webp',
                'system/logo.svg',
                'settings/logo.png',
                'settings/logo.jpg',
                'settings/logo.jpeg',
                'settings/logo.webp',
                'settings/logo.svg',
                'logo.png',
                'logo.jpg',
                'logo.jpeg',
                'logo.webp',
                'logo.svg',
            ];

            foreach ($preferred as $path) {
                if ($disk->exists($path)) {
                    return $path;
                }
            }

            foreach ($disk->allFiles() as $path) {
                $lowerPath = strtolower($path);
                $basename = strtolower(pathinfo($path, PATHINFO_FILENAME));
                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

                if (! in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
                    continue;
                }

                $inBrandFolder = str_starts_with($lowerPath, 'branding/')
                    || str_starts_with($lowerPath, 'system/')
                    || str_starts_with($lowerPath, 'settings/')
                    || str_contains($lowerPath, '/branding/')
                    || str_contains($lowerPath, '/system/')
                    || str_contains($lowerPath, '/settings/');

                if (
                    $inBrandFolder
                    || $basename === 'logo'
                    || str_contains($basename, 'system-logo')
                    || str_contains($basename, 'platform-logo')
                    || str_contains($basename, 'brand-logo')
                ) {
                    return $path;
                }
            }

            return null;
        })();
    }
}
