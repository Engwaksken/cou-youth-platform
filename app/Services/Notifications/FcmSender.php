<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends one push notification to one device through Firebase Cloud Messaging's HTTP v1 API.
 *
 * Authenticates with the Firebase service-account key (services.fcm.credentials_path): a signed
 * JWT is exchanged for a Google access token, cached until shortly before it expires.
 */
class FcmSender
{
    public const SENT = 'sent';

    /** The token no longer belongs to an installed app: forget it. */
    public const INVALID_TOKEN = 'invalid_token';

    public const FAILED = 'failed';

    public function isConfigured(): bool
    {
        return (bool) config('services.fcm.enabled')
            && filled(config('services.fcm.project_id'))
            && is_readable((string) config('services.fcm.credentials_path'));
    }

    /**
     * @param  array<string, scalar|null>  $data  extra values the app reads (all sent as strings)
     */
    public function send(string $token, string $title, string $body, array $data = []): string
    {
        $projectId = (string) config('services.fcm.project_id');

        $response = Http::timeout(15)
            ->withToken($this->accessToken())
            ->acceptJson()
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map(fn ($value) => (string) $value, array_filter($data, fn ($value) => $value !== null)),
                    'android' => ['priority' => 'HIGH', 'notification' => ['sound' => 'default']],
                    'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
                ],
            ]);

        if ($response->successful()) {
            return self::SENT;
        }

        $status = (string) data_get($response->json(), 'error.status', '');
        $code = (string) data_get($response->json(), 'error.details.0.errorCode', '');
        if ($response->status() === 404 || $status === 'NOT_FOUND' || $code === 'UNREGISTERED' || ($status === 'INVALID_ARGUMENT' && str_contains($response->body(), 'registration token'))) {
            return self::INVALID_TOKEN;
        }

        Log::warning('FCM push failed', ['status' => $response->status(), 'error' => mb_substr($response->body(), 0, 500)]);

        return self::FAILED;
    }

    private function accessToken(): string
    {
        $credentials = $this->credentials();
        $cacheKey = 'fcm_access_token_'.sha1($credentials['client_email']);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($credentials): string {
            $now = time();
            $jwt = $this->jwt([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], $credentials['private_key']);

            $response = Http::asForm()->timeout(15)->post($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            $token = (string) data_get($response->json(), 'access_token', '');
            if (! $response->successful() || $token === '') {
                throw new RuntimeException('Could not sign in to Firebase: '.mb_substr($response->body(), 0, 300));
            }

            return $token;
        });
    }

    /** @return array{client_email: string, private_key: string, token_uri?: string} */
    private function credentials(): array
    {
        $path = (string) config('services.fcm.credentials_path');
        $json = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            throw new RuntimeException('The Firebase service-account key at FCM_CREDENTIALS_PATH is missing or not valid.');
        }

        return $json;
    }

    /** @param  array<string, mixed>  $claims */
    private function jwt(array $claims, string $privateKey): string
    {
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $unsigned = $encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$encode((string) json_encode($claims));

        if (! openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the Firebase request with the service-account key.');
        }

        return $unsigned.'.'.$encode($signature);
    }
}
