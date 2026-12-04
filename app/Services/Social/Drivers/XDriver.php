<?php

declare(strict_types=1);

namespace App\Services\Social\Drivers;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Str;

/**
 * X (Twitter) API v2 with OAuth 1.0a user keys: these do not expire, unlike
 * OAuth 2 user tokens. The app needs "Read and write" permission.
 */
final class XDriver extends AbstractDriver
{
    private const API = 'https://api.x.com/2';

    /** X counts every link as 23 characters. */
    private const LINK_LENGTH = 23;

    public static function credentialFields(): array
    {
        return [
            'consumer_key' => 'API key (consumer key)',
            'consumer_secret' => 'API key secret',
            'access_token' => 'Access token',
            'access_token_secret' => 'Access token secret',
        ];
    }

    public function publish(SocialAccount $account, SocialPost $post): array
    {
        $url = self::API.'/tweets';
        $response = $this->http()
            ->withHeaders(['Authorization' => $this->oauthHeader($account, 'POST', $url)])
            ->asJson()
            ->post($url, ['text' => $this->message($post, 280, self::LINK_LENGTH)]);

        $this->failIfRefused('X', $response);
        $id = (string) $response->json('data.id', '');
        $handle = ltrim((string) $account->handle, '@');

        return [
            'id' => $id ?: null,
            'url' => $id !== '' ? 'https://x.com/'.($handle !== '' ? $handle : 'i').'/status/'.$id : null,
        ];
    }

    public function verify(SocialAccount $account): string
    {
        $url = self::API.'/users/me';
        $response = $this->http()
            ->withHeaders(['Authorization' => $this->oauthHeader($account, 'GET', $url)])
            ->get($url);
        $this->failIfRefused('X', $response);

        return '@'.$response->json('data.username', ltrim((string) $account->handle, '@'));
    }

    /** OAuth 1.0a HMAC-SHA1 header. JSON bodies are not part of the signature. */
    private function oauthHeader(SocialAccount $account, string $method, string $url, array $query = []): string
    {
        $consumerSecret = $this->credential($account, 'consumer_secret', 'X API key secret');
        $tokenSecret = $this->credential($account, 'access_token_secret', 'X access token secret');

        $oauth = [
            'oauth_consumer_key' => $this->credential($account, 'consumer_key', 'X API key'),
            'oauth_nonce' => Str::random(32),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => (string) time(),
            'oauth_token' => $this->credential($account, 'access_token', 'X access token'),
            'oauth_version' => '1.0',
        ];

        $params = array_merge($oauth, $query);
        ksort($params);
        $paramString = implode('&', array_map(
            fn ($key, $value) => rawurlencode((string) $key).'='.rawurlencode((string) $value),
            array_keys($params),
            $params,
        ));

        $base = strtoupper($method).'&'.rawurlencode($url).'&'.rawurlencode($paramString);
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $base, rawurlencode($consumerSecret).'&'.rawurlencode($tokenSecret), true));

        return 'OAuth '.implode(', ', array_map(
            fn ($key, $value) => rawurlencode($key).'="'.rawurlencode($value).'"',
            array_keys($oauth),
            $oauth,
        ));
    }
}
