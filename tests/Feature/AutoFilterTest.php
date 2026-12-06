<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Filter forms apply by themselves on admin, youth and public pages (partials/auto-filter). */
class AutoFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_list_pages_load_the_auto_filter(): void
    {
        config(['cou_auth.admin_two_factor' => false, 'cou_auth.step_up.enabled' => false]);
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.content.index'))->assertOk()
            ->assertSee('cou-auto-filter', false)
            ->assertSee('method="get" class="filters"', false);
    }

    public function test_public_search_loads_the_auto_filter_but_not_the_header_search_dialog(): void
    {
        $this->get(route('public.search', ['q' => 'worship']))->assertOk()
            ->assertSee('cou-auto-filter', false)
            ->assertSee('class="search-dialog-form" method="GET" data-no-auto-filter', false);
    }
}
