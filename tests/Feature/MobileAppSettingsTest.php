<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileAppSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        return $admin;
    }

    public function test_admin_sees_the_mobile_app_tab(): void
    {
        $this->actingAs($this->superAdmin())->get(route('admin.settings.index'))->assertOk()
            ->assertSee('id="settings-mobile-app"', false)
            ->assertSee('name="android_package_name"', false)
            ->assertSee('name="play_store_url"', false)
            ->assertSee('name="app_store_url"', false);
    }

    public function test_admin_saves_package_name_and_store_links_and_the_website_shows_them(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'android_package_name' => 'org.couyouth.app',
            'play_store_url' => 'https://play.google.com/store/apps/details?id=org.couyouth.app',
            'app_store_url' => 'https://apps.apple.com/ug/app/cou-youth/id1234567890',
        ])->assertSessionHasNoErrors();

        $this->assertSame('org.couyouth.app', SiteSetting::get('android_package_name'));

        $this->get(route('home'))->assertOk()
            ->assertSee('https://play.google.com/store/apps/details?id=org.couyouth.app', false)
            ->assertSee('https://apps.apple.com/ug/app/cou-youth/id1234567890', false)
            ->assertSee('Google Play')
            ->assertSee('App Store');

        $this->get(route('public.privacy'))->assertOk()->assertSee('class="app-store-badges"', false);
    }

    public function test_play_link_is_built_from_the_package_name_when_left_blank(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'android_package_name' => 'org.couyouth.app',
            'play_store_url' => '',
            'app_store_url' => '',
        ])->assertSessionHasNoErrors();

        $this->get(route('home'))->assertOk()
            ->assertSee('https://play.google.com/store/apps/details?id=org.couyouth.app', false)
            ->assertDontSee('Download on the');
    }

    public function test_no_app_buttons_when_nothing_is_set(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee('class="app-store-badges"', false);
    }

    public function test_invalid_package_name_and_foreign_store_links_are_rejected(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'android_package_name' => 'not a package',
            'play_store_url' => 'https://example.com/store/apps/details?id=org.couyouth.app',
            'app_store_url' => 'http://apps.apple.com/app/id1',
        ])->assertSessionHasErrors(['android_package_name', 'play_store_url', 'app_store_url']);

        $this->assertNull(SiteSetting::get('android_package_name'));
    }

    public function test_admin_sets_the_mobile_api_address_and_the_branding_api_serves_it(): void
    {
        $this->getJson('/api/v1/branding')->assertOk()->assertJsonPath('data.api_base_url', null);

        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'mobile_api_base_url' => 'https://API.example.org/',
        ])->assertSessionHasNoErrors();

        $this->assertSame('https://api.example.org/api/v1', SiteSetting::get('mobile_api_base_url'));
        $this->getJson('/api/v1/branding')->assertOk()
            ->assertJsonPath('data.api_base_url', 'https://api.example.org/api/v1')
            ->assertJsonPath('data.app_links.package_name', null);
    }

    public function test_mobile_api_address_keeps_an_existing_api_path_and_can_be_cleared(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put(route('admin.settings.update'), ['mobile_api_base_url' => 'https://example.org/api/v1/'])->assertSessionHasNoErrors();
        $this->assertSame('https://example.org/api/v1', SiteSetting::get('mobile_api_base_url'));

        $this->actingAs($admin)->put(route('admin.settings.update'), ['mobile_api_base_url' => ''])->assertSessionHasNoErrors();
        $this->getJson('/api/v1/branding')->assertJsonPath('data.api_base_url', null);
    }

    public function test_mobile_api_address_must_be_https(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'mobile_api_base_url' => 'http://example.org/api/v1',
        ])->assertSessionHasErrors('mobile_api_base_url');
    }
}
