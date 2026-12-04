<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Social\SocialPublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

final class PublishDueSocialPosts extends Command
{
    protected $signature = 'social:publish-due';

    protected $description = 'Publish scheduled social media posts whose time has come';

    public function handle(SocialPublisher $publisher): int
    {
        if (! Schema::hasTable('social_posts')) {
            return self::SUCCESS;
        }

        $count = $publisher->publishDue();
        $this->info($count === 0 ? 'No scheduled posts are due.' : "Published {$count} scheduled post(s).");

        return self::SUCCESS;
    }
}
