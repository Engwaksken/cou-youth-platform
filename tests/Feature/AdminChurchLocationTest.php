<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ChurchLocation;
use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminChurchLocationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'organisation_unit_id' => null, 'is_active' => true]);

        return $user;
    }

    private function church(string $name = "St Luke's Ntinda"): OrganisationUnit
    {
        return OrganisationUnit::query()->create(['type' => 'local_church', 'name' => $name, 'is_active' => true]);
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin())
            ->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()]);
    }

    public function test_admin_adds_updates_and_deletes_a_location(): void
    {
        $church = $this->church();

        $this->asAdmin()->post(route('admin.church-locations.store'), [
            'organisation_unit_id' => $church->id,
            'address' => 'Ntinda, Kampala',
            'latitude' => '0.3540',
            'longitude' => '32.6150',
            'service_times' => 'Sundays 8am',
            'phone' => '0772000001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $location = ChurchLocation::query()->sole();
        $this->assertSame("St Luke's Ntinda", $location->name, 'the name comes from the church');

        $this->asAdmin()->put(route('admin.church-locations.update', $location), [
            'organisation_unit_id' => $church->id,
            'address' => 'Ntinda Road, Kampala',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Ntinda Road, Kampala', $location->fresh()->address);

        $this->asAdmin()->get(route('admin.church-locations.index'))
            ->assertOk()
            ->assertSee("St Luke&#039;s Ntinda", false);

        $this->asAdmin()->delete(route('admin.church-locations.destroy', $location))->assertRedirect();
        $this->assertSame(0, ChurchLocation::query()->count());
    }

    public function test_locator_page_links_to_the_church_import(): void
    {
        $admin = $this->admin();
        $importUrl = route('admin.organisation-units.index', ['import' => 1]);

        $this->actingAs($admin)->get(route('admin.church-locations.index'))
            ->assertOk()
            ->assertSee('href="'.$importUrl.'"', false)
            ->assertSee('Import churches');

        // The link opens Church Structure with the import window already open.
        $this->actingAs($admin)->get($importUrl)
            ->assertOk()
            ->assertSee("window.openModal('unit-import')", false);
        $this->actingAs($admin)->get(route('admin.organisation-units.index'))
            ->assertDontSee("window.openModal('unit-import')", false);
    }

    public function test_a_church_has_one_location(): void
    {
        $church = $this->church();
        ChurchLocation::query()->create(['organisation_unit_id' => $church->id, 'address' => 'Ntinda']);

        $this->asAdmin()->post(route('admin.church-locations.store'), ['organisation_unit_id' => $church->id])
            ->assertSessionHasErrors(['organisation_unit_id' => 'This church already has a location. Edit that one instead.']);

        $this->assertSame(1, ChurchLocation::query()->count());
    }
}
