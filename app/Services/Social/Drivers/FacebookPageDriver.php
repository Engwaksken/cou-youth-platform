<?php

declare(strict_types=1);

namespace App\Services\Social\Drivers;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Arr;

/**
 * Facebook Page via the Graph API, using a long-lived Page access token
 * (pages_manage_posts + pages_read_engagement).
 */
final class FacebookPageDriver extends AbstractDriver
{
    public static function credentialFields(): array
    {
        return [
            'page_id' => 'Page ID',
            'access_token' => 'Page access token (long-lived)',
        ];
    }

    public static function graphUrl(SocialAccount $account, string $path): string
    {
        $version = trim((string) Arr::get($account->settings ?? [], 'graph_version', ''), '/ ');

        return 'https://graph.facebook.com/'.($version !== '' ? $version.'/' : '').ltrim($path, '/');
    }

    public function publish(SocialAccount $account, SocialPost $post): array
    {
        $pageId = $this->credential($account, 'page_id', 'Facebook Page ID');
        $token = $this->credential($account, 'access_token', 'Facebook Page access token');

        if ($post->imageUrl()) {
            // A photo post; the link goes in the caption.
            $response = $this->http()->asForm()->post(self::graphUrl($account, $pageId.'/photos'), [
                'url' => $post->imageUrl(),
                'caption' => $this->message($post, 60000),
                'access_token' => $token,
            ]);
        } else {
            $response = $this->http()->asForm()->post(self::graphUrl($account, $pageId.'/feed'), array_filter([
                'message' => trim($post->body),
                'link' => $post->link_url ?: null,
                'access_token' => $token,
            ]));
        }

        $this->failIfRefused('Facebook', $response);
        $id = (string) ($response->json('post_id') ?? $response->json('id') ?? '');

        return ['id' => $id ?: null, 'url' => $id !== '' ? 'https://www.facebook.com/'.$id : null];
    }

    public function verify(SocialAccount $account): string
    {
        $response = $this->http()->get(self::graphUrl($account, $this->credential($account, 'page_id', 'Facebook Page ID')), [
            'fields' => 'name',
            'access_token' => $this->credential($account, 'access_token', 'Facebook Page access token'),
        ]);
        $this->failIfRefused('Facebook', $response);

        return (string) $response->json('name', $account->name);
    }
}
