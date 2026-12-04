<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SocialMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_post_goes_to_every_chosen_account(): void
    {
        $this->fakePlatforms();
        $facebook = $this->facebook();
        $telegram = $this->telegram();

        $this->actingAs($this->admin())->post(route('admin.social.posts.store'), [
            'body' => 'Youth Sunday is this weekend!',
            'link_url' => 'https://example.org/youth-sunday',
            'account_ids' => [$facebook->id, $telegram->id],
        ])->assertRedirect(route('admin.social.index'))->assertSessionHas('success', 'Posted to 2 accounts.');

        $post = SocialPost::query()->firstOrFail();
        $this->assertSame('published', $post->status);
        $this->assertSame(2, $post->targets()->where('status', 'published')->count());
        $this->assertDatabaseHas('social_post_targets', ['social_account_id' => $facebook->id, 'external_id' => '111_222', 'external_url' => 'https://www.facebook.com/111_222']);
        $this->assertDatabaseHas('social_post_targets', ['social_account_id' => $telegram->id, 'external_url' => 'https://t.me/couyouth/77']);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com/111/feed') && $r['message'] === 'Youth Sunday is this weekend!' && $r['link'] === 'https://example.org/youth-sunday');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sendMessage') && $r['chat_id'] === '@couyouth');
    }

    public function test_the_same_post_is_never_sent_twice_to_one_account(): void
    {
        $this->fakePlatforms();
        $facebook = $this->facebook();
        $telegram = $this->telegram();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.social.posts.store'), [
            'body' => 'Join our Bible study.', 'account_ids' => [$facebook->id],
        ]);

        // Same words (different spacing and case) to Facebook again, plus Telegram for the first time.
        $this->actingAs($admin)->post(route('admin.social.posts.store'), [
            'body' => '  join our   Bible study. ', 'account_ids' => [$facebook->id, $telegram->id],
        ])->assertSessionHas('success', fn ($message) => str_contains($message, 'Skipped (already posted there): COU Youth Facebook'));

        $this->assertSame(1, SocialPostTarget::query()->where('social_account_id', $facebook->id)->count());
        $this->assertSame(1, SocialPostTarget::query()->where('social_account_id', $telegram->id)->count());
        Http::assertSentCount(2);

        // Only Facebook this time: nothing to send at all.
        $this->actingAs($admin)->post(route('admin.social.posts.store'), [
            'body' => 'Join our Bible study.', 'account_ids' => [$facebook->id],
        ])->assertSessionHasErrors('account_ids');
        $this->assertSame(2, SocialPost::query()->count());
    }

    public function test_a_news_story_is_shared_once_per_account_unless_reposted_on_purpose(): void
    {
        $this->fakePlatforms();
        $facebook = $this->facebook();
        $admin = $this->admin();
        $story = Content::query()->create(['type' => 'news', 'title' => 'Camp report', 'slug' => 'camp-report', 'body' => 'It was great.', 'status' => 'published', 'published_at' => now()->subDay()]);

        $this->actingAs($admin)->post(route('admin.social.posts.store'), [
            'body' => 'Read the camp report', 'source' => 'content:'.$story->id, 'account_ids' => [$facebook->id],
        ]);
        $this->assertDatabaseHas('social_posts', ['source_type' => 'content', 'source_id' => $story->id, 'link_url' => route('public.news.show', $story)]);

        // Different words, same story: blocked.
        $this->actingAs($admin)->post(route('admin.social.posts.store'), [
            'body' => 'In case you missed it: the camp report', 'source' => 'content:'.$story->id, 'account_ids' => [$facebook->id],
        ])->assertSessionHasErrors('account_ids');

        // Ticking "Post again" allows it.
        $this->actingAs($admin)->post(route('admin.social.posts.store'), [
            'body' => 'In case you missed it: the camp report', 'source' => 'content:'.$story->id, 'account_ids' => [$facebook->id], 'allow_repost' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, SocialPostTarget::query()->where('status', 'published')->count());
    }

    public function test_a_lost_connection_is_marked_unknown_and_never_resent_automatically(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));
        $facebook = $this->facebook();

        $this->actingAs($this->admin())->post(route('admin.social.posts.store'), [
            'body' => 'Maybe posted', 'account_ids' => [$facebook->id],
        ]);

        $target = SocialPostTarget::query()->firstOrFail();
        $this->assertSame('unknown', $target->status);
        $this->assertSame('failed', $target->post->status);

        // The scheduler does not pick it up again.
        $this->artisan('social:publish-due')->assertSuccessful();
        $this->assertSame(1, $target->refresh()->attempts);

        // And the same text cannot be queued again to that account while the outcome is unknown.
        $this->actingAs($this->admin())->post(route('admin.social.posts.store'), [
            'body' => 'Maybe posted', 'account_ids' => [$facebook->id],
        ])->assertSessionHasErrors('account_ids');
    }

    public function test_refused_posts_can_be_retried(): void
    {
        Http::fakeSequence('graph.facebook.com/*')
            ->push(['error' => ['message' => 'Invalid OAuth access token.']], 400)
            ->push(['id' => '111_333']);
        $facebook = $this->facebook();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.social.posts.store'), ['body' => 'Try me', 'account_ids' => [$facebook->id]]);
        $target = SocialPostTarget::query()->firstOrFail();
        $this->assertSame('failed', $target->status);
        $this->assertStringContainsString('Invalid OAuth access token', (string) $target->error);

        $this->actingAs($admin)->post(route('admin.social.posts.retry', $target))->assertSessionHas('success');
        $this->assertSame('published', $target->refresh()->status);
        $this->assertSame('published', $target->post->refresh()->status);
    }

    public function test_scheduled_posts_are_published_when_due(): void
    {
        $this->fakePlatforms();
        $telegram = $this->telegram();

        $this->actingAs($this->admin())->post(route('admin.social.posts.store'), [
            'body' => 'Later', 'account_ids' => [$telegram->id], 'scheduled_at' => now()->addHour()->format('Y-m-d H:i:s'),
        ])->assertSessionHasNoErrors();

        $post = SocialPost::query()->firstOrFail();
        $this->assertSame('scheduled', $post->status);
        Http::assertNothingSent();

        $this->travel(2)->hours();
        $this->artisan('social:publish-due')->assertSuccessful();
        $this->assertSame('published', $post->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_x_posts_are_signed_and_kept_within_280_characters(): void
    {
        Http::fake(['api.x.com/*' => Http::response(['data' => ['id' => '999']], 201)]);
        $x = SocialAccount::create([
            'platform' => 'x', 'name' => 'COU Youth X', 'handle' => '@couyouth', 'is_active' => true,
            'credentials' => ['consumer_key' => 'ck', 'consumer_secret' => 'cs', 'access_token' => 'at', 'access_token_secret' => 'ats'],
        ]);

        $this->actingAs($this->admin())->post(route('admin.social.posts.store'), [
            'body' => str_repeat('Grace and peace. ', 40), 'link_url' => 'https://example.org/a-very-long-link-to-the-full-story', 'account_ids' => [$x->id],
        ]);

        Http::assertSent(function (Request $r) {
            $text = $r['text'];
            $countedLength = mb_strlen(str_replace('https://example.org/a-very-long-link-to-the-full-story', str_repeat('x', 23), $text));

            return $r->url() === 'https://api.x.com/2/tweets'
                && str_starts_with($r->header('Authorization')[0] ?? '', 'OAuth oauth_consumer_key="ck"')
                && str_contains($r->header('Authorization')[0], 'oauth_signature=')
                && str_ends_with($text, 'https://example.org/a-very-long-link-to-the-full-story')
                && $countedLength <= 280;
        });
        $this->assertDatabaseHas('social_post_targets', ['external_url' => 'https://x.com/couyouth/status/999']);
    }

    public function test_instagram_needs_a_picture(): void
    {
        Http::fake();
        $instagram = SocialAccount::create(['platform' => 'instagram', 'name' => 'COU Youth IG', 'is_active' => true, 'credentials' => ['ig_user_id' => '55', 'access_token' => 'tok']]);

        $this->actingAs($this->admin())->post(route('admin.social.posts.store'), ['body' => 'No picture', 'account_ids' => [$instagram->id]]);

        $target = SocialPostTarget::query()->firstOrFail();
        $this->assertSame('failed', $target->status);
        $this->assertStringContainsString('Instagram needs a picture', (string) $target->error);
        Http::assertNothingSent();
    }

    public function test_only_super_admins_manage_accounts_but_content_managers_can_post(): void
    {
        $this->fakePlatforms();
        $facebook = $this->facebook();
        $manager = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $manager->id, 'role' => 'content_manager', 'is_active' => true]);

        $this->actingAs($manager)->get(route('admin.social.index'))->assertOk()->assertDontSee('Add account');
        $this->actingAs($manager)->post(route('admin.social.posts.store'), ['body' => 'From the content team', 'account_ids' => [$facebook->id]])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('admin.social.accounts.store'), ['platform' => 'x', 'name' => 'Sneaky'])->assertForbidden();
        $this->actingAs($manager)->post(route('admin.social.accounts.verify', $facebook))->assertForbidden();
    }

    public function test_super_admin_adds_an_account_with_encrypted_keys_and_it_shows_in_the_footer(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.social.index'))->assertOk()->assertSee('Add social media account');

        $this->actingAs($admin)->post(route('admin.social.accounts.store'), [
            'platform' => 'facebook',
            'name' => 'COU Youth Facebook',
            'handle' => 'couyouth',
            'profile_url' => 'https://facebook.com/couyouth',
            'credentials' => ['page_id' => '111', 'access_token' => 'super-secret-token', 'bot_token' => 'ignored'],
            'is_active' => '1',
            'show_in_footer' => '1',
        ])->assertSessionHasNoErrors();

        $account = SocialAccount::query()->firstOrFail();
        $this->assertSame(['page_id' => '111', 'access_token' => 'super-secret-token'], $account->credentials);
        $this->assertStringNotContainsString('super-secret-token', (string) $account->getRawOriginal('credentials'));

        // Blank key fields keep what was saved.
        $this->actingAs($admin)->put(route('admin.social.accounts.update', $account), [
            'platform' => 'facebook', 'name' => 'COU Youth on Facebook', 'profile_url' => 'https://facebook.com/couyouth',
            'credentials' => ['page_id' => '111', 'access_token' => ''], 'is_active' => '1', 'show_in_footer' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('super-secret-token', $account->refresh()->credentials['access_token']);

        $this->get(route('home'))->assertOk()->assertSee('platform-footer-social', false)->assertSee('https://facebook.com/couyouth', false)->assertSee('fab fa-facebook', false);
    }

    public function test_connection_check_reports_the_platform_name(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['name' => 'Church of Uganda Youth', 'id' => '111'])]);
        $facebook = $this->facebook();

        $this->actingAs($this->admin())->post(route('admin.social.accounts.verify', $facebook))
            ->assertSessionHas('success', 'Connected: Facebook Page answered as "Church of Uganda Youth".');
        $this->assertNotNull($facebook->refresh()->verified_at);
    }

    private function fakePlatforms(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '111_222']),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77, 'chat' => ['username' => 'couyouth']]]),
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function facebook(): SocialAccount
    {
        return SocialAccount::create(['platform' => 'facebook', 'name' => 'COU Youth Facebook', 'is_active' => true, 'credentials' => ['page_id' => '111', 'access_token' => 'page-token']]);
    }

    private function telegram(): SocialAccount
    {
        return SocialAccount::create(['platform' => 'telegram', 'name' => 'COU Youth Telegram', 'is_active' => true, 'credentials' => ['bot_token' => '123:ABC', 'chat_id' => '@couyouth']]);
    }
}
