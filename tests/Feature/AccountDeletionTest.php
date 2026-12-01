<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->create(['password' => Hash::make('StrongPass123')]);
    }

    public function test_member_can_delete_own_account_through_the_api(): void
    {
        $user = $this->member();
        $user->createToken('phone');
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/me', ['password' => 'StrongPass123'])
            ->assertOk()
            ->assertJsonPath('message', 'Your account has been deleted.');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    }

    public function test_api_deletion_requires_the_correct_password(): void
    {
        $user = $this->member();
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/me', ['password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->deleteJson('/api/v1/me')->assertJsonValidationErrors('password');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_api_deletion_requires_authentication(): void
    {
        $this->deleteJson('/api/v1/me', ['password' => 'StrongPass123'])->assertUnauthorized();
    }

    public function test_last_super_admin_cannot_delete_own_account(): void
    {
        $user = $this->member();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/me', ['password' => 'StrongPass123'])->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_public_privacy_and_deletion_pages_render(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Privacy Policy');
        $this->get('/account/delete')->assertOk()->assertSee('Sign in to continue');
    }

    public function test_member_can_delete_own_account_on_the_website(): void
    {
        $user = $this->member();

        $this->actingAs($user)->get('/account/delete')->assertOk()->assertSee('Permanently delete my account');

        $this->actingAs($user)
            ->delete('/account/delete', ['password' => 'StrongPass123', 'confirm' => '1'])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_website_deletion_rejects_wrong_password(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->delete('/account/delete', ['password' => 'wrong', 'confirm' => '1'])
            ->assertSessionHasErrorsIn('accountDeletion', 'password');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }
}
