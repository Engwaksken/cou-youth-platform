<?php

declare(strict_types=1);

namespace App\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR codes drawn on this server, so what they hold (ticket links) is never sent elsewhere. */
final class QrCode
{
    /** Inline SVG markup, for web pages. */
    public static function svg(string $data, int $size = 240): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd)))->writeString($data);

        // Drop the XML declaration so it can sit inside HTML.
        return (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /** PNG bytes, for emails (most mail apps do not show SVG). Null when GD is not installed. */
    public static function png(string $data, int $size = 320): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        try {
            return (new Writer(new GDLibRenderer($size, 2)))->writeString($data);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
