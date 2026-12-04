<?php

declare(strict_types=1);

namespace App\Services\Social\Drivers;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Social\SocialPublishException;

/**
 * Instagram professional account via the Graph API (instagram_content_publish).
 * Instagram only accepts posts with a picture: create a media container, then publish it.
 */
final class InstagramDriver extends AbstractDriver
{
    public static function credentialFields(): array
    {
        return [
            'ig_user_id' => 'Instagram business account ID',
            'access_token' => 'Access token (from the linked Facebook Page)',
        ];
    }

    public function publish(SocialAccount $account, SocialPost $post): array
    {
        $userId = $this->credential($account, 'ig_user_id', 'Instagram account ID');
        $token = $this->credential($account, 'access_token', 'Instagram access token');

        if (! $post->imageUrl()) {
            throw new SocialPublishException('Instagram needs a picture. Attach an image to post here.');
        }

        // Links are not clickable in captions, but still useful to copy.
        $container = $this->http()->asForm()->post(FacebookPageDriver::graphUrl($account, $userId.'/media'), [
            'image_url' => $post->imageUrl(),
            'caption' => $this->message($post, 2200),
            'access_token' => $token,
        ]);
        $this->failIfRefused('Instagram', $container);

        $published = $this->http()->asForm()->post(FacebookPageDriver::graphUrl($account, $userId.'/media_publish'), [
            'creation_id' => (string) $container->json('id'),
            'access_token' => $token,
        ]);
        $this->failIfRefused('Instagram', $published);
        $id = (string) $published->json('id', '');

        $permalink = null;
        if ($id !== '') {
            $details = $this->http()->get(FacebookPageDriver::graphUrl($account, $id), ['fields' => 'permalink', 'access_token' => $token]);
            $permalink = $details->successful() ? $details->json('permalink') : null;
        }

        return ['id' => $id ?: null, 'url' => $permalink ?: $account->profile_url];
    }

    public function verify(SocialAccount $account): string
    {
        $response = $this->http()->get(FacebookPageDriver::graphUrl($account, $this->credential($account, 'ig_user_id', 'Instagram account ID')), [
            'fields' => 'username',
            'access_token' => $this->credential($account, 'access_token', 'Instagram access token'),
        ]);
        $this->failIfRefused('Instagram', $response);

        return '@'.$response->json('username', $account->handle);
    }
}
