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

        return [
            'name' => (string) config('branding.name'),
            'short_name' => (string) config('branding.short_name'),
            'tagline' => (string) config('branding.tagline'),
            'primary_color' => $appearance['primary_color'],
            'secondary_color' => $appearance['secondary_color'],
            'support_email' => config('branding.support_email'),
            'logo_url' => $this->logoUrl(),
            'app_links' => $this->appLinks(),
        ];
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
