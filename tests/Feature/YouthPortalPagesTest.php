<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content;
use App\Models\MissionTeam;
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
}
