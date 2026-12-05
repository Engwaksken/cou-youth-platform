<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\SiteSetting;
use App\Services\Branding\AppearanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BrandingEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_branding_endpoint_is_public_and_returns_platform_identity(): void
    {
        $this->getJson('/api/v1/branding')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.short_name', 'COU Youth Platform')
            ->assertJsonStructure([
                'data' => [
                    'name',
                    'short_name',
                    'tagline',
                    'primary_color',
                    'secondary_color',
                    'accent_color',
                    'background_color',
                    'support_email',
                    'logo_url',
                ],
            ]);
    }

    public function test_the_app_gets_the_theme_colours_set_in_admin_appearance(): void
    {
        SiteSetting::set('primary_color', '#0A7D4F');
        SiteSetting::set('accent_color', '#F25C05');
        SiteSetting::set('background_color', '#F4F8F6');
        AppearanceService::forget();

        $this->getJson('/api/v1/branding')
            ->assertJsonPath('data.primary_color', '#0A7D4F')
            ->assertJsonPath('data.accent_color', '#F25C05')
            ->assertJsonPath('data.background_color', '#F4F8F6');
    }
}
