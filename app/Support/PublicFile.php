<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Browser URL for a file on the "public" disk (served through public/storage).
 *
 * Built from the address the page was requested on, not from APP_URL, so images still load
 * when the site is opened on another host or port (127.0.0.1:8000, a LAN IP, a new domain).
 */
final class PublicFile
{
    public static function url(?string $path): ?string
    {
        $path = trim(str_replace('\\', '/', (string) $path), '/');
        if ($path === '') {
            return null;
        }

        return asset('storage/'.implode('/', array_map('rawurlencode', explode('/', $path))));
    }
}
