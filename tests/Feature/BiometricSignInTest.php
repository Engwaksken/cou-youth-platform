<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DeviceCredential;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Concept 8.2: fingerprint / face sign-in with a device-bound key in the mobile app. */
class BiometricSignInTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: \OpenSSLAsymmetricKey, 1: string} private key and base64 DER public key */
    private function deviceKey(string $name = 'device-a'): array
    {
        // Fixed test-only keys: PHP on Windows cannot generate keys without an openssl.cnf.
        $key = openssl_pkey_get_private(file_get_contents(base_path("tests/Fixtures/keys/{$name}.pem")));
        $pem = openssl_pkey_get_details($key)['key'];
        $der = base64_decode(preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem));

        return [$key, base64_encode($der)];
    }

    private function sign(\OpenSSLAsymmetricKey $key, string $challenge): string
    {
        openssl_sign($challenge, $signature, $key, OPENSSL_ALGO_SHA256);

        return base64_encode($signature);
    }

    private function register(User $user, string $publicKey, string $deviceId = 'pixel-7'): string
    {
        return $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/biometric/devices', ['device_id' => $deviceId, 'name' => 'Pixel 7', 'public_key' => $publicKey])
            ->assertCreated()
            ->json('credential_id');
    }

    public function test_phone_signs_in_with_a_registered_key_and_the_challenge_is_single_use(): void
    {
        $user = User::factory()->create();
        [$key, $public] = $this->deviceKey();
        $credentialId = $this->register($user, $public);
        $this->app['auth']->forgetGuards();

        $challenge = $this->postJson('/api/v1/auth/biometric/challenge', ['credential_id' => $credentialId])->assertOk()->json('challenge');
        $signature = $this->sign($key, $challenge);

        $this->postJson('/api/v1/auth/biometric/login', ['credential_id' => $credentialId, 'signature' => $signature])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token']);

        // Replaying the same signature fails: the challenge was consumed.
        $this->postJson('/api/v1/auth/biometric/login', ['credential_id' => $credentialId, 'signature' => $signature])->assertStatus(422);

        $this->assertNotNull(DeviceCredential::query()->first()->last_used_at);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'device:'.$credentialId]);
    }

    public function test_signature_from_another_key_is_rejected(): void
    {
        $user = User::factory()->create();
        [, $public] = $this->deviceKey();
        [$otherKey] = $this->deviceKey('device-b');
        $credentialId = $this->register($user, $public);
        $this->app['auth']->forgetGuards();

        $challenge = $this->postJson('/api/v1/auth/biometric/challenge', ['credential_id' => $credentialId])->json('challenge');

        $this->postJson('/api/v1/auth/biometric/login', ['credential_id' => $credentialId, 'signature' => $this->sign($otherKey, $challenge)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('signature');
    }

    public function test_only_p256_keys_are_accepted_and_raw_ios_points_are_wrapped(): void
    {
        $user = User::factory()->create();
        $rsa = openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/keys/rsa.pem')));

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/biometric/devices', ['device_id' => 'x', 'name' => 'Old phone', 'public_key' => openssl_pkey_get_details($rsa)['key']])
            ->assertStatus(422)->assertJsonValidationErrors('public_key');

        // iOS SecKeyCopyExternalRepresentation gives the raw 65-byte point (0x04 || X || Y).
        [$key] = $this->deviceKey();
        $ec = openssl_pkey_get_details($key)['ec'];
        $raw = base64_encode("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));

        $this->postJson('/api/v1/auth/biometric/devices', ['device_id' => 'iphone', 'name' => 'iPhone', 'public_key' => $raw])->assertCreated();
    }

    public function test_removing_a_device_revokes_its_sign_in(): void
    {
        $user = User::factory()->create();
        [$key, $public] = $this->deviceKey();
        $credentialId = $this->register($user, $public);

        $this->deleteJson("/api/v1/auth/biometric/devices/{$credentialId}")->assertOk();
        $this->app['auth']->forgetGuards();

        $challenge = $this->postJson('/api/v1/auth/biometric/challenge', ['credential_id' => $credentialId])->assertOk()->json('challenge');
        $this->postJson('/api/v1/auth/biometric/login', ['credential_id' => $credentialId, 'signature' => $this->sign($key, $challenge)])->assertStatus(422);
    }

    public function test_youth_must_verify_phone_before_turning_on_biometric_sign_in(): void
    {
        config(['cou_auth.require_phone_verification' => true]);
        [, $public] = $this->deviceKey();

        $this->actingAs(User::factory()->unverified()->create(), 'sanctum')
            ->postJson('/api/v1/auth/biometric/devices', ['device_id' => 'a', 'name' => 'Phone', 'public_key' => $public])
            ->assertForbidden()->assertJsonPath('code', 'phone_unverified');
    }

    public function test_security_page_lists_passkeys_and_phones_for_youth_and_admins(): void
    {
        $youth = User::factory()->create();
        DeviceCredential::create(['user_id' => $youth->id, 'device_id' => 'd1', 'name' => 'Tecno Spark', 'public_key' => 'x']);

        $this->actingAs($youth)->get(route('account.security'))->assertRedirect(route('youth.profile').'#security');

        $this->actingAs($youth)->get(route('youth.profile'))->assertOk()
            ->assertSee('Tecno Spark')->assertSee('Set up biometric sign-in')->assertSee('Mobile number')->assertSee('Change password');

        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('account.security'))->assertOk()->assertSee('administrator account');
    }

    public function test_user_can_change_password_from_security_settings(): void
    {
        $user = User::factory()->create(['password' => 'OldPassword123!']);

        $this->actingAs($user)->put(route('account.security.password'), [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Your password has been changed.');

        $this->assertTrue(Hash::check('NewPassword456!', $user->fresh()->password));
    }

    public function test_password_change_requires_the_current_password_and_confirmation(): void
    {
        $user = User::factory()->create(['password' => 'OldPassword123!']);

        $this->actingAs($user)->put(route('account.security.password'), [
            'current_password' => 'incorrect',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'does-not-match',
        ])->assertSessionHasErrors(['current_password', 'password']);

        $this->assertTrue(Hash::check('OldPassword123!', $user->fresh()->password));
    }
}
