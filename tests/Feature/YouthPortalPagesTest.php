<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Event;
use App\Models\MissionTeam;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationReceipt;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bible studies, devotions, fellowships, churches, missions and the rest open inside the youth portal once a youth member is signed in. */
class YouthPortalPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PORTAL_MENU = 'id="portalSidebar"';

    private function content(string $type, string $title): Content
    {
        return Content::query()->create([
            'type' => $type, 'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title),
            'body' => 'Body of '.$title, 'status' => 'published', 'published_at' => now()->subMinute(),
        ]);
    }

    /** @return list<string> */
    private function pages(): array
    {
        $study = $this->content('bible_study', 'Walking in Faith');
        $this->content('devotion', 'Morning Light');
        $team = MissionTeam::query()->create(['name' => 'Karamoja Outreach', 'status' => 'active']);

        return [
            route('public.news', ['type' => 'bible_study']),
            route('public.news', ['type' => 'devotion']),
            route('public.news.show', $study),
            route('public.churches', ['type' => 'fellowship']),
            route('public.churches'),
            route('public.missions'),
            route('public.missions.show', $team),
            route('public.events'),
            route('public.courses'),
            route('public.life-groups'),
            route('public.search', ['q' => 'faith']),
        ];
    }

    public function test_signed_in_youth_sees_shared_pages_inside_the_portal(): void
    {
        $youth = User::factory()->create();

        foreach ($this->pages() as $url) {
            $this->actingAs($youth)->get($url)->assertOk()->assertSee(self::PORTAL_MENU, false);
        }
    }

    public function test_visitors_and_administrators_see_the_public_website(): void
    {
        $pages = $this->pages();
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee(self::PORTAL_MENU, false);
        }

        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);
        foreach ($pages as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertDontSee(self::PORTAL_MENU, false);
        }
    }

    public function test_dashboard_devotion_opens_the_devotion_itself(): void
    {
        $devotion = $this->content('devotion', 'Morning Light');

        $this->actingAs(User::factory()->create())->get(route('youth.dashboard'))
            ->assertOk()
            ->assertSee(route('public.news.show', $devotion), false);
    }

    public function test_dashboard_stays_uncluttered(): void
    {
        $youth = User::factory()->create();
        $this->content('devotion', 'Morning Light');
        foreach (range(1, 5) as $i) {
            Event::query()->create(['title' => "Rally {$i}", 'starts_at' => now()->addDays($i), 'status' => 'published', 'currency' => 'UGX']);
        }

        // No updates yet: the panel is left out rather than shown empty.
        $html = (string) $this->actingAs($youth)->get(route('youth.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('From the team', $html);
        $this->assertSame(3, preg_match_all('/<a class="row[ "]/', $html), 'Coming up shows three items at most.');
        $this->assertSame(1, substr_count($html, 'class="today-card'), 'Verse and devotion share one card.');
        $this->assertStringContainsString('Morning Light', $html);

        foreach (range(1, 5) as $i) {
            $notification = PlatformNotification::query()->create(['title' => "Notice {$i}", 'body' => 'Body', 'channel' => 'push', 'is_active' => true]);
            PlatformNotificationReceipt::query()->create(['platform_notification_id' => $notification->id, 'user_id' => $youth->id]);
        }
        $html = (string) $this->actingAs($youth)->get(route('youth.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('From the team', $html);
        $this->assertSame(3, substr_count($html, 'class="update '), 'Updates show three at most.');
    }
}
