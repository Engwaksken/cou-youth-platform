<?php

declare(strict_types=1);

namespace App\Support;

/** Turns a YouTube or Vimeo page link into the address of its embeddable player. */
final class VideoEmbed
{
    public static function url(?string $url): ?string
    {
        $url = (string) $url;
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }
}
