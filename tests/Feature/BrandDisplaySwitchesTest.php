<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class BrandDisplaySwitchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Cache::flush();
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        return $admin;
    }

    public function test_name_and_logo_show_by_default(): void
    {
        SiteSetting::set('short_name', 'KYN');

        $this->get(route('home'))->assertOk()
            ->assertSee('<span class="brand-name">KYN</span>', false)
            ->assertSee('<span class="brand-mark', false);
    }

    public function test_admin_can_hide_the_name_and_the_logo(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'short_name' => 'KYN',
            'show_brand_name' => '0',
            'show_brand_logo' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertSame('0', SiteSetting::get('show_brand_name'));
        $this->assertSame('0', SiteSetting::get('show_brand_logo'));

        $this->get(route('home'))->assertOk()
            ->assertDontSee('<span class="brand-name">', false)
            ->assertDontSee('<span class="brand-mark', false)
            ->assertDontSee('<a class="platform-footer-brand"', false)
            ->assertSee('aria-label="KYN home"', false);
    }

    public function test_admin_can_show_only_the_logo(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'short_name' => 'KYN',
            'show_brand_name' => '0',
            'show_brand_logo' => '1',
        ])->assertSessionHasNoErrors();

        $this->get(route('home'))->assertOk()
            ->assertDontSee('<span class="brand-name">', false)
            ->assertSee('<span class="brand-mark', false);
    }

    public function test_saving_without_the_switches_leaves_them_unchanged(): void
    {
        SiteSetting::set('show_brand_name', '0');

        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'tagline' => 'Growing together.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('0', SiteSetting::get('show_brand_name'));
    }

    public function test_settings_page_shows_the_switches(): void
    {
        $this->actingAs($this->superAdmin())->get(route('admin.settings.index'))->assertOk()
            ->assertSee('name="show_brand_name"', false)
            ->assertSee('name="show_brand_logo"', false);
    }
}
