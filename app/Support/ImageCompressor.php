<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploaded photos small enough for the site and the app.
 *
 * Big phone photos are scaled down (longest side $maxSide) and re-saved until they are
 * under $maxKb: JPEG for photos, WebP for pictures with transparency (PNG when WebP
 * is not available). Files already small enough, animated GIFs, SVGs and anything GD
 * cannot read are stored as uploaded.
 */
final class ImageCompressor
{
    public const DEFAULT_MAX_SIDE = 2400;

    /** Validation size limit for photos that will be compressed: large phone photos pass. */
    public const UPLOAD_MAX_KB = 40960;

    public static function store(UploadedFile $file, string $folder, string $disk, int $maxKb, int $maxSide = self::DEFAULT_MAX_SIDE): string
    {
        $compressed = self::compress($file->getRealPath(), $maxKb, $maxSide);
        if ($compressed === null) {
            return $file->store($folder, $disk);
        }

        [$bytes, $extension] = $compressed;
        $path = trim($folder, '/').'/'.Str::random(40).'.'.$extension;
        Storage::disk($disk)->put($path, $bytes);

        return $path;
    }

    /**
     * @return array{0: string, 1: string}|null  [image bytes, extension], or null to keep the original
     */
    public static function compress(string $sourcePath, int $maxKb, int $maxSide = self::DEFAULT_MAX_SIDE): ?array
    {
        if (! extension_loaded('gd') || ! is_file($sourcePath)) {
            return null;
        }

        $info = @getimagesize($sourcePath);
        if (! $info) {
            return null;
        }
        [$width, $height] = $info;
        $type = $info[2];
        $size = (int) filesize($sourcePath);
        $maxBytes = $maxKb * 1024;

        if ($size <= $maxBytes && max($width, $height) <= $maxSide) {
            return null; // already fine
        }
        if ($type === IMAGETYPE_GIF && self::isAnimatedGif($sourcePath) && $size <= $maxBytes) {
            return null;
        }

        // GD holds about 5 bytes a pixel: the decoded original plus the resized copies.
        $side = min($maxSide, max($width, $height));
        $needed = (int) ($width * $height * 5.5 + $side * $side * 11) + 48 * 1024 * 1024;
        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < memory_get_usage() + $needed) {
            @ini_set('memory_limit', (string) (memory_get_usage() + $needed));
        }

        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
            IMAGETYPE_GIF => @imagecreatefromgif($sourcePath),
            default => false,
        };
        if (! $image) {
            return null;
        }

        if ($type === IMAGETYPE_JPEG) {
            $image = self::orient($image, $sourcePath);
            [$width, $height] = [imagesx($image), imagesy($image)];
        }

        $alpha = in_array($type, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true) && self::hasTransparency($image);

        // Scale to the largest allowed size once, then let the full-size original go.
        $scale = $side / max($width, $height);
        $base = self::resize($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), $alpha);
        imagedestroy($image);
        [$width, $height] = [imagesx($base), imagesy($base)];

        try {
            // Lower the quality, then shrink further, until the file fits (never below 640 px).
            for ($attempt = 0; $attempt < 8; $attempt++) {
                $resized = $side >= max($width, $height)
                    ? $base
                    : self::resize($base, max(1, (int) round($width * $side / max($width, $height))), max(1, (int) round($height * $side / max($width, $height))), $alpha);

                foreach ([82, 72, 62] as $quality) {
                    [$bytes, $extension] = self::encode($resized, $alpha, $quality);
                    if ($bytes !== '' && strlen($bytes) <= $maxBytes) {
                        return [$bytes, $extension];
                    }
                }
                if ($resized !== $base) {
                    imagedestroy($resized);
                }

                if ($side <= 640) {
                    break;
                }
                $side = max(640, (int) ($side * 0.75));
            }
        } finally {
            imagedestroy($base);
        }

        return null; // could not get under the limit: validation will report it
    }

    /** @return array{0: string, 1: string} */
    private static function encode(\GdImage $image, bool $alpha, int $quality): array
    {
        ob_start();
        if ($alpha && function_exists('imagewebp')) {
            imagewebp($image, null, $quality);
            $extension = 'webp';
        } elseif ($alpha) {
            imagepng($image, null, 9);
            $extension = 'png';
        } else {
            imageinterlace($image, true);
            imagejpeg($image, null, $quality);
            $extension = 'jpg';
        }

        return [(string) ob_get_clean(), $extension];
    }

    private static function resize(\GdImage $source, int $width, int $height, bool $alpha): \GdImage
    {
        $target = imagecreatetruecolor($width, $height);
        if ($alpha) {
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        } else {
            imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $target;
    }

    /** Phone photos are often stored sideways with an EXIF rotation flag. */
    private static function orient(\GdImage $image, string $path): \GdImage
    {
        $orientation = function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private static function hasTransparency(\GdImage $image): bool
    {
        if (! imageistruecolor($image)) {
            return imagecolortransparent($image) >= 0;
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $step = max(1, (int) (max($w, $h) / 120));
        for ($x = 0; $x < $w; $x += $step) {
            for ($y = 0; $y < $h; $y += $step) {
                if ((imagecolorat($image, $x, $y) >> 24) & 0x7F) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isAnimatedGif(string $path): bool
    {
        $contents = (string) @file_get_contents($path, false, null, 0, 1024 * 1024);

        return preg_match_all('/\x00\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $contents) > 1;
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
