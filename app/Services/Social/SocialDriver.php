<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\SocialPost;

interface SocialDriver
{
    /**
     * Post to the account. Throw SocialPublishException when the platform refused it;
     * a lost connection (Illuminate\Http\Client\ConnectionException) means the outcome is unknown.
     *
     * @return array{id: ?string, url: ?string}
     */
    public function publish(SocialAccount $account, SocialPost $post): array;

    /** Check the saved credentials work. Returns the account's name as the platform reports it. */
    public function verify(SocialAccount $account): string;

    /** @return array<string, string> credential field => label, for the admin form */
    public static function credentialFields(): array;
}
