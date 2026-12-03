<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Branding\BrandingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class BrandingFromSettingsTest extends TestCase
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

    public function test_saved_names_and_tagline_show_on_the_website_and_in_the_api(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'system_name' => 'Kampala Youth Network',
            'short_name' => 'KYN',
            'tagline' => 'Growing together in faith.',
        ])->assertSessionHasNoErrors();

        $this->get(route('home'))->assertOk()
            ->assertSee('<title>Kampala Youth Network</title>', false)
            ->assertSee('<span class="brand-name">KYN</span>', false)
            ->assertSee('Growing together in faith.')
            ->assertSee('<meta name="application-name" content="KYN">', false);

        $this->get(route('public.about'))->assertOk()->assertSee('<title>About | KYN</title>', false);

        $this->getJson('/api/v1/branding')->assertOk()
            ->assertJsonPath('data.name', 'Kampala Youth Network')
            ->assertJsonPath('data.short_name', 'KYN')
            ->assertJsonPath('data.tagline', 'Growing together in faith.');

        $this->getJson(route('pwa.manifest'))->assertOk()
            ->assertJsonPath('name', 'Kampala Youth Network')
            ->assertJsonPath('short_name', 'KYN');
    }

    public function test_short_name_falls_back_to_the_system_name_then_config(): void
    {
        $this->assertSame(config('branding.short_name'), app(BrandingService::class)->data()['short_name']);

        SiteSetting::set('system_name', 'Kampala Youth Network');
        $data = app(BrandingService::class)->data();

        $this->assertSame('Kampala Youth Network', $data['name']);
        $this->assertSame('Kampala Youth Network', $data['short_name']);
        $this->assertSame(config('branding.tagline'), $data['tagline']);
    }

    public function test_a_large_favicon_is_the_app_icon(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'logo' => UploadedFile::fake()->image('logo.png', 600, 300),
            'favicon' => UploadedFile::fake()->image('icon.png', 512, 512),
        ])->assertSessionHasNoErrors();

        $brand = app(BrandingService::class);
        $this->assertSame(SiteSetting::get('favicon'), $brand->appIconPath());

        $data = $this->getJson('/api/v1/branding')->assertOk()->json('data');
        $this->assertNotNull($data['favicon_url']);
        $this->assertNotNull($data['app_icon_url']);

        $this->get(route('pwa.app-icon'))->assertOk();
        $this->getJson(route('pwa.manifest'))->assertJsonPath('icons.0.sizes', '512x512');
        $this->get(route('home'))->assertSee('rel="apple-touch-icon" href="'.$brand->appIconUrl().'"', false);
    }

    public function test_a_small_favicon_leaves_the_logo_as_the_app_icon(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'logo' => UploadedFile::fake()->image('logo.png', 600, 600),
            'favicon' => UploadedFile::fake()->image('icon.png', 32, 32),
        ])->assertSessionHasNoErrors();

        $this->assertSame(SiteSetting::get('logo'), app(BrandingService::class)->appIconPath());
    }

    public function test_web_app_icon_embeds_the_image_instead_of_linking_it(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), [
            'favicon' => UploadedFile::fake()->image('icon.png', 256, 256),
        ])->assertSessionHasNoErrors();

        $svg = $this->get(route('pwa.icon', ['size' => 512]))->assertOk()->getContent();
        $this->assertStringContainsString('href="data:image/png;base64,', $svg);
    }

    public function test_no_icon_uploaded_means_no_app_icon(): void
    {
        $this->getJson('/api/v1/branding')->assertJsonPath('data.app_icon_url', null);
        $this->get(route('pwa.app-icon'))->assertNotFound();
        $this->assertStringContainsString('<text', $this->get(route('pwa.icon', ['size' => 192]))->getContent());
    }
}
