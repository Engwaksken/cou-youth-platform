<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\ChurchLocation;
use App\Models\Content;
use App\Models\Course;
use App\Models\DonationCampaign;
use App\Models\Event;
use App\Models\OrganisationUnit;
use App\Models\PlatformNotification;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Long admin modal forms are split into tabs; every page with them must still render. */
class AdminModalTabsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    public function test_pages_with_tabbed_modal_forms_render_their_tabs(): void
    {
        $unit = OrganisationUnit::query()->create(['name' => 'St Luke Parish', 'type' => 'parish']);
        // Records so the per-item edit modals render too.
        Event::query()->create(['title' => 'Camp', 'starts_at' => now()->addWeek(), 'status' => 'draft', 'currency' => 'UGX']);
        Content::query()->create(['type' => 'news', 'title' => 'Story', 'slug' => 'story', 'body' => 'Body', 'status' => 'draft']);
        Course::query()->create(['title' => 'Course', 'is_published' => true, 'organisation_unit_id' => $unit->id]);
        ChurchLocation::query()->create(['organisation_unit_id' => $unit->id, 'address' => 'Ntinda']);
        DonationCampaign::query()->create(['title' => 'Bursaries', 'slug' => 'bursaries', 'currency' => 'UGX', 'status' => 'draft']);
        DB::table('membership_fees')->insert(['name' => 'Annual fee', 'year' => 2026, 'amount' => 20000, 'currency' => 'UGX', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        PlatformNotification::query()->create(['title' => 'Hello', 'body' => 'Body', 'channel' => 'push', 'is_active' => true]);
        SocialAccount::query()->create(['platform' => 'facebook', 'name' => 'COU Youth FB', 'is_active' => true]);
        $ai = AiSetting::query()->create(['provider' => 'openai', 'model' => 'test-model', 'api_key' => 'secret', 'temperature' => 0.2, 'max_tokens' => 500, 'timeout_seconds' => 30, 'retry_count' => 0, 'is_enabled' => false]);
        $admin = $this->admin();

        $pages = [
            'admin.events.index' => ['Location &amp; contact', 'Registration', 'Poster'],
            'admin.content.index' => ['Details', 'Content', 'Media'],
            'admin.courses.index' => ['Card &amp; images'],
            'admin.organisation-units.index' => ['Contact &amp; location'],
            'admin.missions.index' => ['Team details', 'About &amp; prayer'],
            'admin.academy.index' => ['Track details', 'Courses'],
            'admin.surveys.index' => ['Settings', 'Questions'],
            'admin.payment-gateways.index' => ['Credentials', 'Endpoints &amp; status'],
            'admin.work-plans.index' => ['Owner &amp; schedule'],
            'admin.online-services.index' => ['Description &amp; thumbnail'],
            'admin.ai.index' => ['Provider', 'Limits', 'Prompts', 'ai-new-provider', 'ai-'.$ai->id.'-provider'],
            'admin.church-locations.index' => ['Services &amp; contact', 'location-new-place'],
            'admin.donations.index' => ['Goal &amp; dates', 'campaign-new-main'],
            'admin.membership-fees.index' => ['Unit &amp; description', 'Member &amp; reference', 'fee-new-main', 'payment-new-main'],
            'admin.notifications.index' => ['Audience &amp; schedule', 'notification-new-message'],
            'admin.social.index' => ['API keys', 'social-account-new-account'],
            'admin.users.index' => ['user-create-password', 'user-edit-'.$admin->id.'-password'],
        ];

        foreach ($pages as $route => $tabLabels) {
            $response = $this->actingAs($admin)->get(route($route));
            $response->assertOk()->assertSee('data-form-tabs', false)->assertSee('role="tab"', false);
            foreach ($tabLabels as $label) {
                $response->assertSee($label, false);
            }
        }
    }

    public function test_tab_ids_are_unique_on_a_page_with_many_edit_modals(): void
    {
        foreach (range(1, 3) as $n) {
            Event::query()->create(['title' => 'Event '.$n, 'starts_at' => now()->addDays($n), 'status' => 'draft', 'currency' => 'UGX']);
        }

        $html = (string) $this->actingAs($this->admin())->get(route('admin.events.index'))->getContent();
        preg_match_all('/role="tabpanel" id="([^"]+)"/', $html, $matches);

        $this->assertNotEmpty($matches[1]);
        $this->assertSame(count($matches[1]), count(array_unique($matches[1])), 'Each tab panel id must be unique.');
        $this->assertContains('event-new-basics', $matches[1]);
    }

    public function test_admin_modals_use_standard_widths_and_at_most_two_columns(): void
    {
        $html = (string) $this->actingAs($this->admin())->get(route('admin.events.index'))->assertOk()->getContent();

        $this->assertStringContainsString('.modal-card{width:min(40rem,100%)}', $html);
        $this->assertStringContainsString('.modal-card.large{width:min(48rem,100%)}', $html);
        $this->assertStringContainsString('.modal-card .form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}', $html);
        $this->assertStringNotContainsString('.form-grid{grid-template-columns:repeat(3', $html);
    }
}
