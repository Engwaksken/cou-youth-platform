<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class TestGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adds_a_test_gateway_which_is_always_in_test_mode(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.payment-gateways.index'))->assertOk()->assertSee('Test gateway (no real money)');

        $this->actingAs($admin)->post(route('admin.payment-gateways.store'), [
            'name' => 'Practice payments', 'provider' => 'test', 'currency' => 'UGX', 'test_outcome' => 'failed', 'is_enabled' => '1',
        ])->assertSessionHasNoErrors();

        $gateway = PaymentGateway::query()->where('provider', 'test')->firstOrFail();
        $this->assertTrue((bool) $gateway->is_test_mode);
        $this->assertSame('failed', $gateway->settings['test_outcome']);
    }

    public function test_only_admins_see_and_use_test_gateways(): void
    {
        $gateway = $this->gateway();
        $youth = User::factory()->create();

        Sanctum::actingAs($youth);
        $this->getJson('/api/v1/payment-gateways')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/donations', ['payment_gateway_id' => $gateway->id, 'amount' => 5000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('payment_gateway_id');

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/payment-gateways')->assertOk()->assertJsonPath('data.0.provider', 'test');
    }

    public function test_test_payment_succeeds_without_counting_as_money_raised(): void
    {
        $gateway = $this->gateway();
        Sanctum::actingAs($admin = $this->admin());

        $response = $this->postJson('/api/v1/donations', ['payment_gateway_id' => $gateway->id, 'amount' => 5000, 'currency' => 'UGX'])->assertCreated();
        $id = $response->json('data.donation.id');
        $this->assertSame('test_successful', $response->json('data.donation.status'));
        $this->assertStringStartsWith('TEST-RCP-', (string) $response->json('data.donation.receipt_number'));

        // Checking the status keeps the outcome.
        $this->postJson('/api/v1/donations/'.$id.'/verify')->assertOk()->assertJsonPath('data.status', 'test_successful');

        $this->actingAs($admin)->get(route('admin.donations.index'))->assertOk()->assertSee('Test successful')->assertSee('not counted as money raised');
        $this->assertSame(0, Donation::query()->whereIn('status', ['successful', 'paid', 'completed'])->count());
    }

    public function test_portal_test_payment_and_failure_reason_is_kept(): void
    {
        $gateway = $this->gateway('failed');
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('youth.donations.store'), ['payment_gateway_id' => $gateway->id, 'amount' => 5000, 'currency' => 'UGX'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Test payment failed'));
        $this->assertSame('failed', Donation::query()->latest('id')->value('status'));

        // A real gateway that cannot start: the reason is saved for admins.
        $broken = PaymentGateway::create(['name' => 'Broken', 'slug' => 'broken', 'provider' => 'http', 'currency' => 'UGX', 'is_enabled' => true, 'is_test_mode' => true, 'settings' => []]);
        $this->actingAs($admin)->post(route('youth.donations.store'), ['payment_gateway_id' => $broken->id, 'amount' => 5000, 'currency' => 'UGX'])
            ->assertSessionHasErrors('payment');
        $failed = Donation::query()->where('payment_gateway_id', $broken->id)->firstOrFail();
        $this->assertNotEmpty($failed->gateway_response['error'] ?? null);
        $this->actingAs($admin)->get(route('admin.donations.index'))->assertSee('Why the payment did not start');
    }

    private function gateway(string $outcome = 'success'): PaymentGateway
    {
        return PaymentGateway::create(['name' => 'Practice', 'slug' => 'practice-'.$outcome, 'provider' => 'test', 'currency' => 'UGX', 'is_enabled' => true, 'is_test_mode' => true, 'settings' => ['test_outcome' => $outcome]]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }
}
