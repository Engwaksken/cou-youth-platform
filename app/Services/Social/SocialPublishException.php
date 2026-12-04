<?php

declare(strict_types=1);

namespace App\Services\Social;

use Illuminate\Http\Client\Response;
use RuntimeException;

/** The platform answered and refused the request, so nothing was posted. */
final class SocialPublishException extends RuntimeException
{
    public static function fromResponse(string $platform, Response $response): self
    {
        $json = $response->json();
        $message = data_get($json, 'error.message')
            ?? data_get($json, 'detail')
            ?? data_get($json, 'description')
            ?? data_get($json, 'message')
            ?? data_get($json, 'errors.0.message')
            ?? $response->reason();

        return new self(sprintf('%s refused the post (HTTP %d): %s', $platform, $response->status(), mb_strimwidth((string) $message, 0, 400, '…')));
    }
}
