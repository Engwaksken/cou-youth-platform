<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Services\Social\Drivers\FacebookPageDriver;
use App\Services\Social\Drivers\InstagramDriver;
use App\Services\Social\Drivers\LinkedInDriver;
use App\Services\Social\Drivers\TelegramDriver;
use App\Services\Social\Drivers\XDriver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Write once, publish everywhere, never twice.
 *
 * Double posting is prevented three ways:
 *  1. the same text + link is never queued again for an account that already has it;
 *  2. a news story or event is shared once per account unless an admin asks to repost;
 *  3. each send is claimed atomically, and a send whose outcome was lost is marked
 *     "unknown" and never retried automatically.
 */
final class SocialPublisher
{
    /** @var array<string, class-string<SocialDriver>> */
    public const DRIVERS = [
        'facebook' => FacebookPageDriver::class,
        'instagram' => InstagramDriver::class,
        'x' => XDriver::class,
        'linkedin' => LinkedInDriver::class,
        'telegram' => TelegramDriver::class,
    ];

    public function driverFor(SocialAccount $account): SocialDriver
    {
        $class = self::DRIVERS[$account->platform] ?? null;
        if (! $class) {
            throw new InvalidArgumentException($account->label().' does not support posting from the platform.');
        }

        return app($class);
    }

    /**
     * Create a post and its targets, leaving out accounts that would get a duplicate.
     *
     * @param  array{body: string, link_url?: ?string, image_path?: ?string, source_type?: ?string, source_id?: ?int, scheduled_at?: mixed}  $data
     * @param  Collection<int, SocialAccount>  $accounts
     * @return array{post: ?SocialPost, skipped: list<string>}
     */
    public function compose(array $data, Collection $accounts, ?int $userId, bool $allowRepost = false): array
    {
        $hash = SocialPost::hashFor($data['body'], $data['link_url'] ?? null);
        $skipped = [];

        $accounts = $accounts->filter(function (SocialAccount $account) use ($hash, $data, $allowRepost, &$skipped): bool {
            $already = SocialPostTarget::query()
                ->where('social_account_id', $account->id)
                ->whereIn('status', SocialPostTarget::OCCUPIED_STATUSES)
                ->whereHas('post', function ($query) use ($hash, $data, $allowRepost): void {
                    $query->where(function ($q) use ($hash, $data, $allowRepost): void {
                        $q->where('content_hash', $hash);
                        if (! $allowRepost && ! empty($data['source_type']) && ! empty($data['source_id'])) {
                            $q->orWhere(fn ($s) => $s->where('source_type', $data['source_type'])->where('source_id', $data['source_id']));
                        }
                    });
                })
                ->exists();

            if ($already) {
                $skipped[] = $account->name;
            }

            return ! $already;
        });

        if ($accounts->isEmpty()) {
            return ['post' => null, 'skipped' => $skipped];
        }

        $post = DB::transaction(function () use ($data, $accounts, $hash, $userId): SocialPost {
            $post = SocialPost::create([
                'body' => trim($data['body']),
                'link_url' => $data['link_url'] ?? null,
                'image_path' => $data['image_path'] ?? null,
                'content_hash' => $hash,
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'status' => ! empty($data['scheduled_at']) ? 'scheduled' : 'publishing',
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'created_by' => $userId,
            ]);

            foreach ($accounts as $account) {
                $post->targets()->create(['social_account_id' => $account->id, 'status' => 'queued']);
            }

            return $post;
        });

        return ['post' => $post, 'skipped' => $skipped];
    }

    /** Send every queued target of the post. */
    public function publish(SocialPost $post): SocialPost
    {
        if ($post->status === 'scheduled') {
            $post->forceFill(['status' => 'publishing'])->save();
        }

        $post->targets()->where('status', 'queued')->with('account')->get()
            ->each(fn (SocialPostTarget $target) => $this->send($target, $post));

        $post->refreshStatus();

        return $post->refresh();
    }

    /** Publish scheduled posts whose time has come. Returns how many posts were sent. */
    public function publishDue(): int
    {
        $posts = SocialPost::query()
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->limit(25)
            ->get();

        foreach ($posts as $post) {
            // Claim the post so two overlapping runs cannot both send it.
            $claimed = SocialPost::query()->whereKey($post->id)->where('status', 'scheduled')->update(['status' => 'publishing']);
            if ($claimed) {
                $this->publish($post->refresh());
            }
        }

        return $posts->count();
    }

    /** Try a failed (or, once checked by an admin, unknown) target again. */
    public function retry(SocialPostTarget $target): SocialPostTarget
    {
        $requeued = SocialPostTarget::query()
            ->whereKey($target->id)
            ->whereIn('status', ['failed', 'unknown'])
            ->update(['status' => 'queued', 'error' => null]);

        if ($requeued) {
            $target->refresh();
            $this->send($target, $target->post);
            $target->post->refreshStatus();
        }

        return $target->refresh();
    }

    private function send(SocialPostTarget $target, SocialPost $post): void
    {
        // Atomic claim: only one process ever moves a target from queued to publishing.
        $claimed = SocialPostTarget::query()
            ->whereKey($target->id)
            ->where('status', 'queued')
            ->update(['status' => 'publishing', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);

        if (! $claimed) {
            return;
        }

        $account = $target->account;

        try {
            if (! $account || ! $account->is_active) {
                throw new SocialPublishException('This account is switched off.');
            }

            $result = $this->driverFor($account)->publish($account, $post);

            $target->forceFill([
                'status' => 'published',
                'external_id' => $result['id'] ?? null,
                'external_url' => $result['url'] ?? null,
                'error' => null,
                'published_at' => now(),
            ])->save();
            $account->forceFill(['last_error' => null])->save();
        } catch (ConnectionException) {
            // The request may have reached the platform: do not risk posting twice.
            $target->forceFill([
                'status' => 'unknown',
                'error' => 'The connection dropped while posting. Check the account: if the post is not there, retry it.',
            ])->save();
        } catch (SocialPublishException|InvalidArgumentException $exception) {
            $target->forceFill(['status' => 'failed', 'error' => mb_strimwidth($exception->getMessage(), 0, 1000)])->save();
            $account?->forceFill(['last_error' => mb_strimwidth($exception->getMessage(), 0, 1000)])->save();
        } catch (Throwable $exception) {
            report($exception);
            $target->forceFill(['status' => 'failed', 'error' => 'Unexpected error while posting. See the application log.'])->save();
        }
    }
}
