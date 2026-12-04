<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GatewayStatusUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_saves_a_status_url_with_a_reference_placeholder(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.payment-gateways.store'), [
            'name' => 'Pesapal',
            'provider' => 'pesapal',
            'currency' => 'UGX',
            'initialize_url' => 'https://pay.example.com/api/payments',
            'status_url' => 'https://pay.example.com/api/payments/{reference}/status',
            'api_key' => 'key-1',
        ])->assertSessionHasNoErrors();

        $gateway = PaymentGateway::query()->where('slug', 'pesapal')->firstOrFail();
        $this->assertSame('https://pay.example.com/api/payments/{reference}/status', $gateway->settings['status_url']);

        $this->actingAs($admin)->post(route('admin.payment-gateways.store'), [
            'name' => 'Broken', 'provider' => 'http', 'currency' => 'UGX', 'status_url' => 'not a url {reference}',
        ])->assertSessionHasErrors('status_url');
    }

    public function test_generic_gateway_status_is_read_from_the_status_url(): void
    {
        Http::fake(['pay.example.com/*' => Http::response(['status' => 'COMPLETED', 'transaction_id' => 'TX-9'])]);
        $gateway = $this->genericGateway('https://pay.example.com/api/payments/{reference}/status');
        $donation = $this->donation($gateway);

        $status = app(PaymentGatewayManager::class)->queryDonationStatus($donation, $gateway);

        $this->assertSame('successful', $status['status']);
        $this->assertSame('TX-9', $status['transaction_id']);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->url() === 'https://pay.example.com/api/payments/'.$donation->reference.'/status'
            && $r->hasHeader('Authorization', 'Bearer key-1'));
    }

    public function test_status_url_without_placeholder_gets_the_reference_as_a_query(): void
    {
        Http::fake(['pay.example.com/*' => Http::response(['data' => ['status' => 'FAILED']])]);
        $gateway = $this->genericGateway('https://pay.example.com/status?merchant=cou');
        $donation = $this->donation($gateway);

        $this->assertSame('failed', app(PaymentGatewayManager::class)->queryDonationStatus($donation, $gateway)['status']);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://pay.example.com/status?merchant=cou&reference='.$donation->reference);
    }

    public function test_reconcile_checks_generic_gateways_only_when_they_have_a_status_url(): void
    {
        Http::fake(['pay.example.com/*' => Http::response(['status' => 'SUCCESSFUL'])]);
        $withStatus = $this->donation($this->genericGateway('https://pay.example.com/status/{reference}'));
        $withoutStatus = $this->donation($this->genericGateway(null));

        $this->artisan('payments:reconcile-pending')->assertSuccessful();

        $this->assertSame('successful', $withStatus->refresh()->status);
        $this->assertSame('pending', $withoutStatus->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_form_lists_each_providers_fields_and_endpoints(): void
    {
        PaymentGateway::create(['name' => 'ioTec', 'slug' => 'iotec', 'provider' => 'iotec', 'currency' => 'UGX', 'credentials' => ['wallet_id' => 'wallet-secret-7f3a'], 'settings' => [], 'is_enabled' => true, 'is_test_mode' => true]);

        $this->actingAs($this->admin())->get(route('admin.payment-gateways.index'))->assertOk()
            ->assertSee('data-gateway-form', false)
            ->assertSee('data-field="status_url"', false)
            ->assertSee('data-field="wallet_id"', false)
            ->assertSee('Status URL')
            // The browser config knows ioTec's real addresses and which fields it uses.
            ->assertSee('{base}\/collections\/external-id\/{reference}', false)
            ->assertSee('"iotec":{"fields":["country","base_url","client_id","client_secret","wallet_id","charges_category","callback_url"]', false)
            ->assertSee(url('/api/v1/payments/webhooks'), false)
            // The saved wallet ID is never printed, only that one is saved.
            ->assertDontSee('wallet-secret-7f3a')
            ->assertSee('Saved. Leave blank to keep it');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    private function genericGateway(?string $statusUrl): PaymentGateway
    {
        return PaymentGateway::create([
            'name' => 'Generic',
            'slug' => 'generic-'.Str::lower(Str::random(5)),
            'provider' => 'http',
            'currency' => 'UGX',
            'credentials' => ['api_key' => 'key-1'],
            'settings' => array_filter(['initialize_url' => 'https://pay.example.com/init', 'status_url' => $statusUrl]),
            'is_enabled' => true,
            'is_test_mode' => true,
        ]);
    }

    private function donation(PaymentGateway $gateway): Donation
    {
        return Donation::create([
            'reference' => (string) Str::uuid(),
            'payment_gateway_id' => $gateway->id,
            'amount' => 10000,
            'currency' => 'UGX',
            'status' => 'pending',
            'is_anonymous' => false,
        ]);
    }
}
