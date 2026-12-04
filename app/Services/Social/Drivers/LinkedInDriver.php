<?php

declare(strict_types=1);

namespace App\Services\Social\Drivers;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Arr;

/**
 * LinkedIn Page via the Posts API (w_organization_social). LinkedIn retires API
 * versions about a year after release, so the version is a setting.
 */
final class LinkedInDriver extends AbstractDriver
{
    public static function credentialFields(): array
    {
        return [
            'organization_id' => 'Organization (Page) ID',
            'access_token' => 'Access token',
        ];
    }

    public function publish(SocialAccount $account, SocialPost $post): array
    {
        $payload = [
            'author' => 'urn:li:organization:'.$this->credential($account, 'organization_id', 'LinkedIn organization ID'),
            'commentary' => $this->escape(trim($post->body)),
            'visibility' => 'PUBLIC',
            'distribution' => [
                'feedDistribution' => 'MAIN_FEED',
                'targetEntities' => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];

        if ($post->link_url) {
            $payload['content'] = ['article' => [
                'source' => $post->link_url,
                'title' => mb_strimwidth(strtok(trim($post->body), "\n") ?: $post->link_url, 0, 200, '…'),
            ]];
        }

        $response = $this->client($account)->asJson()->post('https://api.linkedin.com/rest/posts', $payload);
        $this->failIfRefused('LinkedIn', $response);

        $id = (string) ($response->header('x-restli-id') ?: $response->json('id', ''));

        return ['id' => $id ?: null, 'url' => $id !== '' ? 'https://www.linkedin.com/feed/update/'.$id.'/' : null];
    }

    public function verify(SocialAccount $account): string
    {
        $id = $this->credential($account, 'organization_id', 'LinkedIn organization ID');
        $response = $this->client($account)->get('https://api.linkedin.com/rest/organizations/'.$id);
        $this->failIfRefused('LinkedIn', $response);

        return (string) ($response->json('localizedName') ?? $account->name);
    }

    private function client(SocialAccount $account)
    {
        $version = (string) Arr::get($account->settings ?? [], 'api_version', '');
        if (! preg_match('/^\d{6}$/', $version)) {
            // A recent monthly release; override in the account settings if LinkedIn rejects it.
            $version = now()->subMonths(2)->format('Ym');
        }

        return $this->http()
            ->withToken($this->credential($account, 'access_token', 'LinkedIn access token'))
            ->withHeaders(['LinkedIn-Version' => $version, 'X-Restli-Protocol-Version' => '2.0.0']);
    }

    /** LinkedIn's "little text" format reserves these characters. */
    private function escape(string $text): string
    {
        return preg_replace('/([\\\\|{}@\[\]()<>#*_~])/', '\\\\$1', $text) ?? $text;
    }
}
