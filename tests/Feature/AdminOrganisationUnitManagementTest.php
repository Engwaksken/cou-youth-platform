<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AdminOrganisationUnitManagementTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create([
            'user_id' => $user->id,
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        return $user;
    }

    public function test_admin_can_create_and_manage_diocese_and_local_church_under_it(): void
    {
        $admin = $this->superAdmin();
        $province = OrganisationUnit::query()->where('type', 'province')->firstOrFail();
        $diocese = OrganisationUnit::query()->where('type', 'diocese')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.organisation-units.index'))
            ->assertOk()
            ->assertSee('Diocese')
            ->assertSee('data-parent-type="province"', false)
            ->assertSee('data-diocese-picker', false)
            ->assertSee('Units by type')
            ->assertSee('Units added')
            ->assertSee('Largest dioceses')
            ->assertSee('Youth by diocese');

        $this->post(route('admin.organisation-units.store'), [
            'type' => 'diocese',
            'name' => 'New Test Diocese',
            'parent_id' => $province->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $parish = OrganisationUnit::query()->create([
            'type' => 'parish',
            'name' => 'Test Parish',
            'parent_id' => $diocese->id,
            'is_active' => true,
        ]);

        $this->post(route('admin.organisation-units.store'), [
            'type' => 'local_church',
            'name' => 'Test Local Church',
            'parent_id' => $parish->id,
            'diocese_picker' => $diocese->id,
            'code' => 'TEST-LOCAL',
            'email' => 'church@example.test',
            'phone' => '+256700000000',
            'address' => 'Test town',
            'latitude' => 0.3136,
            'longitude' => 32.5811,
            'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $church = OrganisationUnit::query()->where('name', 'Test Local Church')->firstOrFail();
        $this->assertDatabaseHas('organisation_units', [
            'name' => 'Test Local Church',
            'type' => 'local_church',
            'parent_id' => $parish->id,
            'address' => 'Test town',
            'latitude' => 0.3136,
            'longitude' => 32.5811,
            'is_active' => true,
        ]);

        $this->put(route('admin.organisation-units.update', $church), [
            'type' => 'local_church',
            'name' => 'Updated Local Church',
            'parent_id' => $parish->id,
            'diocese_picker' => $diocese->id,
            'code' => 'TEST-LOCAL-2',
            'email' => 'updated@example.test',
            'phone' => '+256700000001',
            'address' => 'Updated town',
            'latitude' => 0.4,
            'longitude' => 32.6,
            'is_active' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organisation_units', [
            'id' => $church->id,
            'name' => 'Updated Local Church',
            'code' => 'TEST-LOCAL-2',
            'email' => 'updated@example.test',
            'phone' => '+256700000001',
            'address' => 'Updated town',
            'latitude' => 0.4,
            'longitude' => 32.6,
            'is_active' => false,
        ]);
    }

    public function test_local_church_must_belong_to_the_selected_diocese(): void
    {
        $admin = $this->superAdmin();
        $dioceses = OrganisationUnit::query()->where('type', 'diocese')->orderBy('id')->take(2)->get();
        $this->assertCount(2, $dioceses);
        $parish = OrganisationUnit::query()->create([
            'type' => 'parish',
            'name' => 'Scoped Parish',
            'parent_id' => $dioceses[0]->id,
            'is_active' => true,
        ]);

        $this->from(route('admin.organisation-units.index'))->actingAs($admin)->post(route('admin.organisation-units.store'), [
            'type' => 'local_church',
            'name' => 'Wrong Diocese Church',
            'parent_id' => $parish->id,
            'diocese_picker' => $dioceses[1]->id,
        ])->assertRedirect(route('admin.organisation-units.index'))
            ->assertSessionHasErrors('parent_id');

        $this->assertDatabaseMissing('organisation_units', ['name' => 'Wrong Diocese Church']);
    }

    public function test_store_accepts_form_encoded_string_values(): void
    {
        $admin = $this->superAdmin();
        $province = OrganisationUnit::query()->where('type', 'province')->firstOrFail();
        $diocese = OrganisationUnit::query()->where('type', 'diocese')->firstOrFail();

        $this->actingAs($admin)->from(route('admin.organisation-units.index'))->post(route('admin.organisation-units.store'), [
            'name' => 'Form Diocese',
            'type' => 'diocese',
            'diocese_picker' => '',
            'parent_id' => (string) $province->id,
            'code' => '',
            'email' => '',
            'phone' => '0700 000 000',
            'address' => '',
            'latitude' => '',
            'longitude' => '',
            'is_active' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organisation_units', ['name' => 'Form Diocese', 'parent_id' => $province->id, 'phone' => '0700 000 000']);

        $this->post(route('admin.organisation-units.store'), [
            'name' => 'Form Local Church',
            'type' => 'local_church',
            'diocese_picker' => (string) $diocese->id,
            'parent_id' => (string) $diocese->id,
            'code' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organisation_units', ['name' => 'Form Local Church', 'parent_id' => $diocese->id]);
    }

    public function test_unit_charts_sit_in_tabs(): void
    {
        $response = $this->actingAs($this->superAdmin())->get(route('admin.organisation-units.index'))->assertOk();

        foreach (['units-chart-type', 'units-chart-added', 'units-chart-dioceses', 'units-chart-youth'] as $panel) {
            $response->assertSee('data-tab-target="'.$panel.'"', false)->assertSee('id="'.$panel.'"', false);
        }
    }
}
