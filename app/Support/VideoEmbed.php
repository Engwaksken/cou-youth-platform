<?php

declare(strict_types=1);

namespace App\Support;

/** Turns a YouTube or Vimeo page link into the address of its embeddable player. */
final class VideoEmbed
{
    private const YOUTUBE = '~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~';

    public static function url(?string $url): ?string
    {
        $url = (string) $url;
        if ($id = self::youtubeId($url)) {
            return 'https://www.youtube-nocookie.com/embed/'.$id;
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }

    public static function youtubeId(?string $url): ?string
    {
        return preg_match(self::YOUTUBE, (string) $url, $m) ? $m[1] : null;
    }

    /** YouTube's own still for a video link, used as a card picture when no image was uploaded. */
    public static function thumbnail(?string $url): ?string
    {
        $id = self::youtubeId($url);

        return $id ? 'https://i.ytimg.com/vi/'.$id.'/hqdefault.jpg' : null;
    }
}
