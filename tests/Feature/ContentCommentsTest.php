<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentComment;
use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Members comment on posts; comments show after moderation. Plus admin-visible payment failure reasons. */
class ContentCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function article(): Content
    {
        return Content::query()->create(['type' => 'devotion', 'title' => 'Be still', 'slug' => 'be-still', 'body' => 'Text', 'status' => 'published', 'published_at' => now()->subHour()]);
    }

    private function member(string $name = 'Grace Akello'): User
    {
        return User::factory()->create(['name' => $name, 'phone' => '256772000111', 'phone_verified_at' => now()]);
    }

    public function test_member_comment_waits_for_moderation_and_then_shows_to_everyone(): void
    {
        $post = $this->article();
        $member = $this->member();

        $this->actingAs($member)->post(route('content.comments.store', $post), ['body' => 'This blessed me today!'])
            ->assertRedirect(route('public.news.show', $post).'#comments');

        $comment = ContentComment::query()->sole();
        $this->assertSame('pending', $comment->status);

        // The writer sees it, marked as waiting; others do not.
        $this->get(route('public.news.show', $post))->assertSee('This blessed me today!')->assertSee('Waiting for a moderator');
        $this->actingAs($this->member('Someone Else'))->get(route('public.news.show', $post))->assertDontSee('This blessed me today!');

        $comment->update(['status' => 'approved']);
        auth()->logout();
        $this->get(route('public.news.show', $post))->assertSee('This blessed me today!')->assertSee('Grace Akello')->assertSee('Sign in to join the conversation');
    }

    public function test_guests_cannot_comment_and_members_can_delete_only_their_own(): void
    {
        $post = $this->article();
        $this->post(route('content.comments.store', $post), ['body' => 'Hello'])->assertRedirect(route('login'));

        $owner = $this->member();
        $comment = ContentComment::query()->create(['content_id' => $post->id, 'user_id' => $owner->id, 'body' => 'Mine', 'status' => 'approved']);

        $this->actingAs($this->member('Other'))->delete(route('content.comments.destroy', $comment))->assertForbidden();
        $this->actingAs($owner)->delete(route('content.comments.destroy', $comment))->assertRedirect();
        $this->assertModelMissing($comment);
    }

    public function test_failed_payment_reason_from_the_provider_is_shown_to_admins(): void
    {
        $donation = Donation::create(['reference' => (string) Str::uuid(), 'amount' => 10000, 'currency' => 'UGX', 'status' => 'failed', 'is_anonymous' => false,
            'gateway_response' => ['status' => 'Failed', 'statusMessage' => 'Insufficient balance on payer account']]);
        $this->assertSame('Insufficient balance on payer account', $donation->failureReason());

        $started = Donation::create(['reference' => (string) Str::uuid(), 'amount' => 10000, 'currency' => 'UGX', 'status' => 'failed', 'is_anonymous' => false,
            'gateway_response' => ['error' => 'Unable to authenticate with ioTec Pay: invalid_client', 'stage' => 'start']]);
        $this->assertStringContainsString('invalid_client', $started->failureReason());

        $ok = Donation::create(['reference' => (string) Str::uuid(), 'amount' => 10000, 'currency' => 'UGX', 'status' => 'successful', 'is_anonymous' => false, 'gateway_response' => ['statusMessage' => 'Success']]);
        $this->assertNull($ok->failureReason());
    }
}
