<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Branding\AppearanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AdminFontsAndResponsiveTablesTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    public function test_admin_pages_use_the_fonts_chosen_in_appearance(): void
    {
        SiteSetting::set('heading_font', 'Playfair Display');
        SiteSetting::set('body_font', 'Nunito');
        AppearanceService::forget();

        $this->actingAs($this->superAdmin())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('family=Playfair+Display', false)
            ->assertSee('family=Nunito', false)
            ->assertSee("--font-display:'Playfair Display'", false)
            ->assertSee("--font-body:'Nunito'", false)
            ->assertSee('--font-sans:var(--font-body)', false);
    }

    public function test_the_admin_login_page_uses_the_brand_fonts_too(): void
    {
        SiteSetting::set('body_font', 'Poppins');
        AppearanceService::forget();

        $this->get(route('admin.login'))->assertOk()
            ->assertSee('family=Poppins', false)
            ->assertSee('font-family:var(--font-body,Arial,sans-serif)', false);
    }

    public function test_admin_and_youth_pages_load_the_responsive_tables(): void
    {
        $this->actingAs($this->superAdmin())->get(route('admin.organisation-units.index'))->assertOk()
            ->assertSee('window.enhanceTables', false)
            ->assertSee('table.rt td::before', false);

        $youth = User::factory()->create();
        $this->actingAs($youth)->get(route('youth.dashboard'))->assertOk()->assertSee('window.enhanceTables', false);
    }
}
