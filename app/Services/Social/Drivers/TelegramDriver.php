<?php

declare(strict_types=1);

namespace App\Services\Social\Drivers;

use App\Models\SocialAccount;
use App\Models\SocialPost;

/** Telegram channel through a bot that is an admin of the channel. */
final class TelegramDriver extends AbstractDriver
{
    public static function credentialFields(): array
    {
        return [
            'bot_token' => 'Bot token (from @BotFather)',
            'chat_id' => 'Channel (@channelname or numeric chat ID)',
        ];
    }

    public function publish(SocialAccount $account, SocialPost $post): array
    {
        $chatId = $this->credential($account, 'chat_id', 'Telegram channel');

        $response = $post->imageUrl()
            ? $this->http()->asJson()->post($this->url($account, 'sendPhoto'), [
                'chat_id' => $chatId,
                'photo' => $post->imageUrl(),
                'caption' => $this->message($post, 1024),
            ])
            : $this->http()->asJson()->post($this->url($account, 'sendMessage'), [
                'chat_id' => $chatId,
                'text' => $this->message($post, 4096),
            ]);

        $this->failIfRefused('Telegram', $response);
        $messageId = (string) $response->json('result.message_id', '');
        $username = $response->json('result.chat.username') ?: (str_starts_with($chatId, '@') ? substr($chatId, 1) : null);

        return [
            'id' => $messageId ?: null,
            'url' => $messageId !== '' && $username ? 'https://t.me/'.$username.'/'.$messageId : null,
        ];
    }

    public function verify(SocialAccount $account): string
    {
        $response = $this->http()->get($this->url($account, 'getChat'), ['chat_id' => $this->credential($account, 'chat_id', 'Telegram channel')]);
        $this->failIfRefused('Telegram', $response);

        return (string) $response->json('result.title', $account->name);
    }

    private function url(SocialAccount $account, string $method): string
    {
        return 'https://api.telegram.org/bot'.$this->credential($account, 'bot_token', 'Telegram bot token').'/'.$method;
    }
}
