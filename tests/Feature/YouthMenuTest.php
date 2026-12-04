<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ChurchLocation;
use App\Models\Event;
use App\Models\OrganisationUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The youth portal menu: Home, Grow, Connect, Events & Missions, Serve, Media & Talent, News, plus the account menu under the avatar. */
class YouthMenuTest extends TestCase
{
    use RefreshDatabase;

    private function page(string $url): string
    {
        return (string) $this->actingAs(User::factory()->create())->get($url)->assertOk()->getContent();
    }

    private function sidebar(string $url): string
    {
        $html = $this->page($url);
        $start = strpos($html, 'id="portalSidebar"');
        $this->assertNotFalse($start, 'Sidebar not found.');

        return substr($html, $start, strpos($html, '</aside>', $start) - $start);
    }

    private function accountMenu(string $url): string
    {
        $html = $this->page($url);
        $start = strpos($html, 'data-me-menu');
        $this->assertNotFalse($start, 'Account menu not found.');

        return substr($html, $start, strpos($html, '</details>', $start) - $start);
    }

    public function test_menu_has_the_agreed_sections_in_order(): void
    {
        $side = $this->sidebar(route('youth.dashboard'));

        $positions = [];
        foreach (['Grow', 'Connect', 'Events &amp; Missions', 'Serve', 'Media &amp; Talent', 'News'] as $section) {
            $positions[] = strpos($side, '<span class="label">'.$section.'</span>');
        }
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'Sections appear in the agreed order.');

        foreach (['Bible', 'Devotions', 'Prayer', 'Courses', 'Leadership', 'Mentoring', 'Life Groups', 'Fellowships', 'Church Locator', 'Calendar', 'Outreach', 'Give', 'Media Library', 'Talent', 'Pastoral Messages'] as $label) {
            $this->assertStringContainsString('<span class="label">'.e($label).'</span>', $side, $label.' is in the menu');
        }
    }

    public function test_menu_stays_short_and_lists_each_page_once(): void
    {
        $side = $this->sidebar(route('youth.dashboard'));

        preg_match_all('/<a href="([^"]+)"[^>]*data-tip=/', $side, $links);
        $this->assertLessThanOrEqual(26, count($links[1]), 'The sidebar stays short.');
        $this->assertSame(count($links[1]), count(array_unique($links[1])), 'No page is listed twice.');
        $this->assertSame(1, substr_count($side, '<span class="label">Life Groups</span>'));
    }

    public function test_personal_pages_live_in_the_account_menu(): void
    {
        $menu = $this->accountMenu(route('youth.dashboard'));

        foreach ([
            'My Profile' => 'youth.profile',
            'My Progress' => 'youth.progress',
            'My Certificates' => 'youth.certificates',
            'Updates' => 'youth.notifications',
            'Surveys' => 'youth.surveys',
            'Settings' => 'youth.notification-preferences',
            'Security' => 'account.security',
            'Report a Concern' => 'safeguarding.concerns.create',
        ] as $label => $route) {
            $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route($route), '/').'"[^>]*>\s*<i[^>]*><\/i> <span class="label">'.preg_quote($label, '/').'<\/span>/', $menu, $label.' is in the account menu');
        }
        $this->assertStringContainsString('action="'.route('logout').'"', $menu, 'Log out is in the account menu.');

        $side = $this->sidebar(route('youth.dashboard'));
        $this->assertStringNotContainsString('<span class="label">My Profile</span>', $side);
        $this->assertStringContainsString('href="'.route('safeguarding.concerns.create').'"', $side, 'Report a concern stays one tap away.');
    }

    public function test_menu_links_open_real_pages(): void
    {
        $side = $this->sidebar(route('youth.dashboard'));

        foreach ([
            'Skills &amp; Careers' => 'youth.skills',
            'Volunteer &amp; Serve' => 'youth.volunteering',
            'Youth Directory' => 'youth.directory',
            'Podcasts' => 'youth.podcasts',
            'Pastoral Messages' => 'youth.pastoral-messages',
            'Talent' => 'youth.talent',
            'Mission Teams' => 'youth.missions',
        ] as $label => $route) {
            $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route($route), '/').'"[^>]*>\s*<i[^>]*><\/i> <span class="label">'.preg_quote($label, '/').'<\/span>/', $side, $label.' links to its page');
        }
        foreach ([route('public.news', ['type' => 'bible_study']), route('public.news', ['type' => 'devotion']), route('public.churches', ['type' => 'fellowship'])] as $href) {
            $this->assertStringContainsString('href="'.e($href).'"', $side);
        }
        $this->assertStringNotContainsString('mailto:', $side, 'Message the team opens the compose window, not an email app.');
    }

    public function test_grouped_pages_highlight_their_menu_item_and_link_to_each_other(): void
    {
        foreach (['youth.skills', 'youth.entrepreneurship', 'youth.careers', 'youth.scholarships'] as $route) {
            $side = $this->sidebar(route($route));
            $this->assertSame(1, substr_count($side, 'aria-current="page"'));
            $this->assertMatchesRegularExpression('/class="active"[^>]*aria-current="page"\s*>\s*<i[^>]*><\/i> <span class="label">Skills &amp; Careers</', $side);
        }

        $html = $this->page(route('youth.community'));
        foreach (['youth.volunteering', 'youth.community', 'youth.advocacy'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $html);
        }
    }

    public function test_only_the_matching_filtered_item_is_highlighted(): void
    {
        // The calendar filters itself, so every filter keeps "Calendar" highlighted.
        $side = $this->sidebar(route('youth.calendar', ['category' => 'training']));
        $this->assertSame(1, substr_count($side, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/class="active"[^>]*aria-current="page"\s*>\s*<i[^>]*><\/i> <span class="label">Calendar</', $side);

        $side = $this->sidebar(route('public.churches', ['type' => 'fellowship']));
        $this->assertSame(1, substr_count($side, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/class="active"[^>]*aria-current="page"\s*>\s*<i[^>]*><\/i> <span class="label">Fellowships</', $side);
    }

    public function test_calendar_filters_by_event_level_and_training(): void
    {
        $province = OrganisationUnit::query()->create(['name' => 'Province', 'type' => 'province']);
        $diocese = OrganisationUnit::query()->create(['name' => 'Diocese', 'type' => 'diocese', 'parent_id' => $province->id]);
        $parish = OrganisationUnit::query()->create(['name' => 'Parish', 'type' => 'parish', 'parent_id' => $diocese->id]);
        $make = fn (string $title, ?int $unit, ?string $category = null) => Event::query()->create(['title' => $title, 'organisation_unit_id' => $unit, 'category' => $category, 'starts_at' => now()->addWeek(), 'status' => 'published', 'currency' => 'UGX']);
        $make('Whole Church Rally', null);
        $make('Provincial Conference', $province->id);
        $make('Diocesan Camp', $diocese->id);
        $make('Parish Youth Night', $parish->id, 'Training');

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('youth.calendar', ['level' => 'provincial']))
            ->assertSee('Whole Church Rally')->assertSee('Provincial Conference')->assertDontSee('Diocesan Camp')->assertDontSee('Parish Youth Night');
        $this->actingAs($user)->get(route('youth.calendar', ['level' => 'diocesan']))
            ->assertSee('Diocesan Camp')->assertDontSee('Provincial Conference');
        $this->actingAs($user)->get(route('youth.calendar', ['level' => 'local']))
            ->assertSee('Parish Youth Night')->assertDontSee('Diocesan Camp');
        $this->actingAs($user)->get(route('youth.calendar', ['category' => 'training']))
            ->assertSee('Parish Youth Night')->assertDontSee('Whole Church Rally');
    }

    public function test_fellowships_filter_on_the_church_locator(): void
    {
        $fellowship = OrganisationUnit::query()->create(['name' => 'Campus Fellowship', 'type' => 'fellowship']);
        $parish = OrganisationUnit::query()->create(['name' => 'Namirembe Parish', 'type' => 'parish']);
        ChurchLocation::query()->create(['organisation_unit_id' => $fellowship->id]);
        ChurchLocation::query()->create(['organisation_unit_id' => $parish->id]);

        $this->get(route('public.churches', ['type' => 'fellowship']))
            ->assertOk()
            ->assertSee('Campus Fellowship')
            ->assertDontSee('Namirembe Parish')
            ->assertSee('Showing fellowships');
    }
}
