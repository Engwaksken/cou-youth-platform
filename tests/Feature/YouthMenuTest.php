<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ChurchLocation;
use App\Models\Event;
use App\Models\OrganisationUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The youth portal menu: Home, Discipleship, Connect, Events, Grow, Serve, Talent, Media, News, Profile. */
class YouthMenuTest extends TestCase
{
    use RefreshDatabase;

    private function sidebar(string $url): string
    {
        $html = (string) $this->actingAs(User::factory()->create())->get($url)->assertOk()->getContent();
        $start = strpos($html, 'id="portalSidebar"');
        $this->assertNotFalse($start, 'Sidebar not found.');

        return substr($html, $start, strpos($html, '</aside>', $start) - $start);
    }

    public function test_menu_has_the_agreed_sections_in_order(): void
    {
        $side = $this->sidebar(route('youth.dashboard'));

        $positions = [];
        foreach (['Discipleship', 'Connect', 'Events', 'Grow', 'Serve', 'Talent', 'Media', 'News', 'Profile'] as $section) {
            $positions[] = strpos($side, '<span class="label">'.$section.'</span>');
        }
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'Sections appear in the agreed order.');

        foreach (['Bible', 'Devotions', 'Church Locator', 'Provincial', 'Diocesan', 'Training', 'Leadership', 'Outreach', 'Videos', 'Documents', 'Announcements', 'Youth News', 'My Certificates', 'Report a concern'] as $label) {
            $this->assertStringContainsString('<span class="label">'.$label.'</span>', $side, $label.' is in the menu');
        }
    }

    public function test_planned_features_are_shown_as_coming_soon_not_links(): void
    {
        $side = $this->sidebar(route('youth.dashboard'));

        foreach (['Skills', 'Entrepreneurship', 'Careers', 'Scholarships'] as $label) {
            $this->assertMatchesRegularExpression('/<span class="nav-soon"[^>]*>\s*<i[^>]*><\/i> <span class="label">'.preg_quote($label, '/').'<\/span><span class="soon-pill">Soon<\/span>/', $side);
            $this->assertDoesNotMatchRegularExpression('/<a [^>]*>\s*<i[^>]*><\/i> <span class="label">'.preg_quote($label, '/').'<\/span>/', $side);
        }
    }

    public function test_new_hubs_are_real_links(): void
    {
        $side = $this->sidebar(route('youth.dashboard'));

        foreach ([
            'Volunteering' => 'youth.volunteering',
            'Community Transformation' => 'youth.community',
            'Advocacy' => 'youth.advocacy',
            'Youth Directory' => 'youth.directory',
            'Podcasts' => 'youth.podcasts',
            'Pastoral Messages' => 'youth.pastoral-messages',
            'Messages' => 'youth.messages',
            'Music' => ['youth.talent', ['area' => 'music']],
            'Sports' => ['youth.talent', ['area' => 'sports']],
            'Arts' => ['youth.talent', ['area' => 'arts']],
            'Other Talents' => ['youth.talent', ['area' => 'other']],
        ] as $label => $route) {
            [$name, $params] = is_array($route) ? $route : [$route, []];
            $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route($name, $params), '/').'"[^>]*>\s*<i[^>]*><\/i> <span class="label">'.preg_quote($label, '/').'<\/span>/', $side, $label.' links to its page');
            $this->assertStringNotContainsString('title="'.$label.' is coming soon"', $side);
        }
        $this->assertStringNotContainsString('mailto:', $side, 'Message the team opens the compose window, not an email app.');
    }

    public function test_filtered_menu_links_point_at_real_filters(): void
    {
        $side = $this->sidebar(route('youth.dashboard'));

        foreach ([
            route('public.news', ['type' => 'bible_study']),
            route('public.news', ['type' => 'devotion']),
            route('youth.calendar', ['level' => 'provincial']),
            route('youth.calendar', ['category' => 'training']),
            route('youth.media', ['type' => 'video']),
            route('public.churches', ['type' => 'fellowship']),
        ] as $href) {
            $this->assertStringContainsString('href="'.e($href).'"', $side);
        }
    }

    public function test_only_the_matching_filtered_item_is_highlighted(): void
    {
        $side = $this->sidebar(route('youth.calendar', ['category' => 'training']));
        $this->assertSame(1, substr_count($side, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/class="active"[^>]*aria-current="page"\s*>\s*<i[^>]*><\/i> <span class="label">Training</', $side);

        $side = $this->sidebar(route('youth.calendar'));
        $this->assertMatchesRegularExpression('/class="active"[^>]*aria-current="page"\s*>\s*<i[^>]*><\/i> <span class="label">All events</', $side);

        // Life Groups is listed under two headings; only the first is highlighted.
        $side = $this->sidebar(route('youth.life-groups'));
        $this->assertSame(1, substr_count($side, 'aria-current="page"'));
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
