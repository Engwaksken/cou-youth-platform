<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class AdminBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private const BULK = ['X-Bulk-Delete' => '1', 'Accept' => 'application/json'];

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function leafUnit(): OrganisationUnit
    {
        $diocese = OrganisationUnit::query()->where('type', 'diocese')->firstOrFail();

        return OrganisationUnit::query()->create(['name' => 'Bulk Test Church', 'type' => 'local_church', 'parent_id' => $diocese->id, 'is_active' => true]);
    }

    public function test_admin_pages_load_the_bulk_delete_script(): void
    {
        $this->actingAs($this->superAdmin())->get(route('admin.organisation-units.index'))->assertOk()
            ->assertSee('id="bulk-delete-modal"', false)
            ->assertSee('X-Bulk-Delete', false);
    }

    public function test_a_bulk_delete_answers_with_json_and_leaves_no_flash_behind(): void
    {
        $unit = $this->leafUnit();

        $this->actingAs($this->superAdmin())
            ->from(route('admin.organisation-units.index'))
            ->delete(route('admin.organisation-units.destroy', $unit), [], self::BULK)
            ->assertOk()
            ->assertExactJson(['ok' => true, 'message' => 'Church structure removed.'])
            ->assertSessionMissing('success');

        $this->assertModelMissing($unit);
    }

    public function test_a_row_the_rules_refuse_is_reported_and_kept(): void
    {
        $unit = $this->leafUnit();
        OrganisationUnit::query()->create(['name' => 'Child', 'type' => 'local_church', 'parent_id' => $unit->id, 'is_active' => true]);

        $this->actingAs($this->superAdmin())
            ->delete(route('admin.organisation-units.destroy', $unit), [], self::BULK)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Move or remove child units first.');

        $this->assertModelExists($unit);
    }

    public function test_errors_flashed_by_a_delete_action_become_a_failed_answer(): void
    {
        Route::middleware('web')->delete('/_bulk-test', fn () => back()->withErrors(['row' => 'This one is in use.']));

        $this->delete('/_bulk-test', [], self::BULK)
            ->assertStatus(422)
            ->assertExactJson(['ok' => false, 'message' => 'This one is in use.'])
            ->assertSessionMissing('errors');
    }

    public function test_ordinary_deletes_still_redirect_with_their_message(): void
    {
        $unit = $this->leafUnit();

        $this->actingAs($this->superAdmin())
            ->from(route('admin.organisation-units.index'))
            ->delete(route('admin.organisation-units.destroy', $unit))
            ->assertRedirect(route('admin.organisation-units.index'))
            ->assertSessionHas('success', 'Church structure removed.');
    }
}
