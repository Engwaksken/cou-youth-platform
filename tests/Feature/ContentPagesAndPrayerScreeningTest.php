<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\OrganisationUnit;
use App\Models\PrayerRequest;
use App\Models\User;
use App\Models\YouthProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContentPagesAndPrayerScreeningTest extends TestCase
{
    use RefreshDatabase;

    private function content(array $overrides = []): Content
    {
        static $n = 0;
        $n++;

        return Content::query()->create(array_merge([
            'type' => 'news',
            'title' => 'Story '.$n,
            'slug' => 'story-'.$n,
            'summary' => 'Summary '.$n,
            'body' => "First paragraph\nSecond paragraph",
            'status' => 'published',
            'published_at' => now()->subHour(),
        ], $overrides));
    }

    // Prayer safeguarding

    public function test_web_prayer_request_mentioning_harm_is_flagged_for_safeguarding_review(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('public.prayer.store'), [
            'subject' => 'Please pray',
            'message' => 'I have been thinking about self harm lately.',
            'visibility' => 'private',
        ])->assertRedirect(route('public.prayer'));

        $this->assertTrue(PrayerRequest::query()->firstOrFail()->requires_safeguarding_review);
    }

    public function test_ordinary_web_prayer_request_is_not_flagged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('public.prayer.store'), [
            'subject' => 'Exams',
            'message' => 'Pray for wisdom in my exams.',
            'visibility' => 'pastoral_team',
        ])->assertRedirect();

        $this->assertFalse(PrayerRequest::query()->firstOrFail()->requires_safeguarding_review);
    }

    public function test_api_prayer_request_uses_the_same_screen(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/prayer-requests', [
            'subject' => 'Help',
            'message' => 'Someone at home has abused me.',
            'visibility' => 'private',
        ])->assertCreated();

        $this->assertTrue(PrayerRequest::query()->firstOrFail()->requires_safeguarding_review);
    }

    public function test_web_prayer_form_no_longer_offers_a_public_option(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('public.prayer'))
            ->assertOk()
            ->assertDontSee('value="public_anonymous"', false);

        $this->actingAs($user)->post(route('public.prayer.store'), [
            'subject' => 'Test',
            'message' => 'Test',
            'visibility' => 'public_anonymous',
        ])->assertSessionHasErrors('visibility');
    }

    public function test_new_prayer_request_form_opens_in_a_modal(): void
    {
        $user = User::factory()->create();

        $html = (string) $this->actingAs($user)->get(route('public.prayer'))
            ->assertOk()
            ->assertSee('New prayer request')
            ->getContent();
        $this->assertMatchesRegularExpression('/<dialog id="prayerDialog"[^>]*>(?:(?!<\/dialog>).)*action="'.preg_quote(route('public.prayer.store'), '/').'"/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<dialog id="prayerDialog"[^>]*data-open-on-load/', $html);

        // A rejected form reopens the modal so the member keeps what they typed.
        $this->from(route('public.prayer'))->post(route('public.prayer.store'), ['subject' => '', 'message' => 'Please pray'])
            ->assertRedirect(route('public.prayer'));
        $this->assertMatchesRegularExpression('/<dialog id="prayerDialog"[^>]*data-open-on-load/', (string) $this->get(route('public.prayer'))->assertSee('Please pray')->getContent());
    }

    public function test_web_prayer_request_records_the_youths_church(): void
    {
        $unit = OrganisationUnit::query()->create(['name' => 'St Paul Parish', 'type' => 'parish']);
        $user = User::factory()->create();
        YouthProfile::create(['user_id' => $user->id, 'organisation_unit_id' => $unit->id, 'date_of_birth' => now()->subYears(20), 'age_category' => 'youth', 'interests' => []]);

        $this->actingAs($user)->post(route('public.prayer.store'), [
            'subject' => 'Family', 'message' => 'Pray for my family.', 'visibility' => 'private',
        ])->assertRedirect();

        $this->assertSame($unit->id, PrayerRequest::query()->firstOrFail()->organisation_unit_id);
    }

    // Scheduled content

    public function test_future_dated_content_is_hidden_from_the_news_page_and_detail_page(): void
    {
        $this->content(['title' => 'Live Story']);
        $future = $this->content(['title' => 'Embargoed Story', 'published_at' => now()->addDay()]);

        $this->get(route('public.news'))
            ->assertOk()
            ->assertSee('Live Story')
            ->assertDontSee('Embargoed Story');

        $this->get(route('public.news.show', $future))->assertNotFound();
    }

    // Detail page

    public function test_published_content_has_a_readable_detail_page(): void
    {
        $item = $this->content(['type' => 'mission', 'title' => 'Mission to Kotido', 'is_official' => true, 'external_url' => 'https://example.org/mission']);
        $this->content(['type' => 'mission', 'title' => 'Mission to Moroto']);

        $this->get(route('public.news.show', $item))
            ->assertOk()
            ->assertSee('Mission to Kotido')
            ->assertSee('First paragraph<br />', false)
            ->assertSee('Official Church communication')
            ->assertSee('https://example.org/mission', false)
            ->assertSee('Mission to Moroto');

        $this->get(route('public.news'))
            ->assertSee(route('public.news.show', $item), false);
    }

    public function test_detail_page_escapes_body_and_drops_unsafe_links(): void
    {
        $item = $this->content(['body' => '<script>alert(1)</script>', 'external_url' => 'javascript:alert(1)']);

        $this->get(route('public.news.show', $item))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:alert(1)', false);
    }

    public function test_draft_content_has_no_detail_page(): void
    {
        $draft = $this->content(['status' => 'draft']);

        $this->get(route('public.news.show', $draft))->assertNotFound();
    }

    public function test_news_page_filters_by_type(): void
    {
        $this->content(['type' => 'resource', 'title' => 'Youth Leader Toolkit']);
        $this->content(['type' => 'news', 'title' => 'Choir Wins']);

        $this->get(route('public.news', ['type' => 'resource']))
            ->assertOk()
            ->assertSee('Resources')
            ->assertSee('Youth Leader Toolkit')
            ->assertDontSee('Choir Wins');
    }
}
