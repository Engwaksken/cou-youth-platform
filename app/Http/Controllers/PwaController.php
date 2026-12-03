<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SiteSetting;
use App\Services\Branding\BrandingService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PwaController extends Controller
{
    public function __construct(private readonly BrandingService $branding) {}

    public function manifest(): Response
    {
        $brand = $this->branding->data();

        // Names already follow Admin > Settings > Branding (see BrandingService).
        $name = trim((string) ($brand['name'] ?? ''));
        $shortName = trim((string) ($brand['short_name'] ?? ''));
        $theme = trim((string) ($brand['primary_color'] ?? '#4B2E83')) ?: '#4B2E83';
        $background = '#ffffff';

        $manifest = [
            'id' => '/',
            'name' => $name !== '' ? $name : 'Church of Uganda Youth Platform',
            'short_name' => $shortName !== '' ? $shortName : 'COU Youth',
            'description' => trim((string) ($brand['tagline'] ?? 'Connect, grow and serve.')),
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait-primary',
            'background_color' => $background,
            'theme_color' => $theme,
            'icons' => [
                ...$this->rasterIconEntries(),
                [
                    'src' => route('pwa.icon', ['size' => 192]),
                    'sizes' => '192x192',
                    'type' => 'image/svg+xml',
                    'purpose' => 'any',
                ],
                [
                    'src' => route('pwa.icon', ['size' => 512]),
                    'sizes' => '512x512',
                    'type' => 'image/svg+xml',
                    'purpose' => 'any maskable',
                ],
            ],
        ];

        return response(
            json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            200,
            [
                'Content-Type' => 'application/manifest+json; charset=UTF-8',
                'Cache-Control' => 'public, max-age=300',
            ],
        );
    }

    public function icon(int $size): Response
    {
        $size = in_array($size, [192, 512], true) ? $size : 192;
        $brand = $this->branding->data();

        $primary = trim((string) ($brand['primary_color'] ?? '#4B2E83')) ?: '#4B2E83';
        $shortName = trim((string) ($brand['short_name'] ?? 'COU Youth')) ?: 'COU Youth';

        $safePrimary = htmlspecialchars($primary, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $safeName = htmlspecialchars($shortName, ENT_QUOTES | ENT_XML1, 'UTF-8');

        // Browsers do not fetch linked images inside an SVG shown as an icon, so the
        // favicon/logo is embedded as a data URI.
        $image = $this->appIconDataUri();

        if ($image !== null) {
            $inner = '<rect x="12%" y="12%" width="76%" height="76%" rx="16%" fill="#ffffff"/>'
                .'<image href="'.htmlspecialchars($image, ENT_QUOTES | ENT_XML1, 'UTF-8').'" x="18%" y="18%" width="64%" height="64%" preserveAspectRatio="xMidYMid meet"/>';
        } else {
            $fontSize = $size === 512 ? 66 : 26;
            $inner = '<text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="Arial, sans-serif" font-size="'.$fontSize.'" font-weight="700">'.$safeName.'</text>';
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'" viewBox="0 0 '.$size.' '.$size.'">'
            .'<rect width="100%" height="100%" rx="20%" fill="'.$safePrimary.'"/>'
            .$inner
            .'</svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * The app icon image as uploaded (favicon when large enough, else the logo). The
     * mobile app's build script downloads this to make its launcher icons.
     */
    public function appIcon(): StreamedResponse
    {
        $path = $this->branding->appIconPath();
        $disk = Storage::disk('public');

        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private const ICON_TYPES = ['png' => 'image/png', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml'];

    private function appIconDataUri(): ?string
    {
        $path = $this->branding->appIconPath();
        if ($path === null) {
            return null;
        }
        $type = self::ICON_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        $disk = Storage::disk('public');
        // Keep the icon response small; very large uploads fall back to the name.
        if ($type === null || $disk->size($path) > 1_500_000) {
            return null;
        }

        return 'data:'.$type.';base64,'.base64_encode((string) $disk->get($path));
    }

    /** @return list<array<string, string>> The uploaded PNG/WebP icon, listed with its real size. */
    private function rasterIconEntries(): array
    {
        $path = $this->branding->appIconPath();
        $extension = $path ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';
        if (! in_array($extension, ['png', 'webp'], true)) {
            return [];
        }
        $size = @getimagesize(Storage::disk('public')->path($path));
        if (! is_array($size) || $size[0] !== $size[1]) {
            return []; // Manifest icons must be square.
        }

        return [[
            'src' => (string) $this->branding->appIconUrl(),
            'sizes' => $size[0].'x'.$size[1],
            'type' => self::ICON_TYPES[$extension],
            'purpose' => 'any',
        ]];
    }

    /** Serve the platform logo through the app, for the same reasons as the favicon. */
    public function logo(\App\Services\Branding\BrandingService $branding): StreamedResponse
    {
        $path = $branding->logoPath();
        $disk = Storage::disk('public');

        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /**
     * Serve the uploaded favicon through the app so it loads even when the
     * public/storage link is missing or APP_URL points at another host.
     */
    public function favicon(): StreamedResponse
    {
        $path = SiteSetting::get('favicon');
        $disk = Storage::disk('public');

        abort_unless(is_string($path) && $path !== '' && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            // An uploaded SVG must never run script when opened directly.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
