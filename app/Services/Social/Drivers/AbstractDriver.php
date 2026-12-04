<?php

declare(strict_types=1);

namespace App\Services\Social\Drivers;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Social\SocialDriver;
use App\Services\Social\SocialPublishException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

abstract class AbstractDriver implements SocialDriver
{
    protected function http(): PendingRequest
    {
        // No automatic retries: a retried POST could publish the same post twice.
        return Http::timeout(25)->connectTimeout(10)->acceptJson();
    }

    protected function credential(SocialAccount $account, string $key, string $label): string
    {
        $value = trim((string) Arr::get(is_array($account->credentials) ? $account->credentials : [], $key, ''));
        if ($value === '') {
            throw new SocialPublishException($label.' is not saved for '.$account->name.'.');
        }

        return $value;
    }

    /** Text plus link, cut to the platform's limit without breaking the link. */
    protected function message(SocialPost $post, int $limit, int $linkLength = 0): string
    {
        $body = trim($post->body);
        $link = trim((string) $post->link_url);

        if ($link === '') {
            return Str::limit($body, $limit - 1, '…');
        }

        // Some platforms (X) count every link as a fixed length.
        $linkCost = $linkLength > 0 ? $linkLength : mb_strlen($link);
        $room = $limit - $linkCost - 2;
        if (str_contains($body, $link)) {
            return Str::limit($body, $limit - 1, '…');
        }

        return Str::limit($body, max(0, $room - 1), '…')."\n\n".$link;
    }

    protected function failIfRefused(string $platform, \Illuminate\Http\Client\Response $response): void
    {
        if (! $response->successful()) {
            throw SocialPublishException::fromResponse($platform, $response);
        }
    }
}
