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
}
