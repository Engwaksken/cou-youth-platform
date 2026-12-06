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

final class IotecPayGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const WALLET = '5e83b187-801e-410e-b76e-f491928547e0';

    public function test_collection_sends_a_mobile_money_prompt_through_iotec(): void
    {
        $this->fakeIotec('Pending');
        $gateway = $this->gateway(testMode: false);
        $donation = $this->donation($gateway);

        $result = app(PaymentGatewayManager::class)->initializeDonation($donation, $gateway);

        $this->assertSame('pending', $result['status']);
        $this->assertSame('iotec-collection-1', $result['provider_reference']);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://id.iotec.io/connect/token'
            && $request['grant_type'] === 'client_credentials'
            && $request['client_id'] === 'client-123');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://pay.iotec.io/api/collections/collect'
            && $request->hasHeader('Authorization', 'Bearer token-abc')
            && $request['category'] === 'MobileMoney'
            && $request['walletId'] === self::WALLET
            && $request['externalId'] === $donation->reference
            && $request['payer'] === '256772123456'
            && $request['currency'] === 'UGX'
            && (float) $request['amount'] === 20000.0
            && $request['transactionChargesCategory'] === 'ChargeWallet');
    }

    public function test_a_pasted_endpoint_or_bare_site_as_base_url_still_reaches_iotec(): void
    {
        foreach (['https://pay.iotec.io/api/collections/collect', 'https://pay.iotec.io/api/collections/collect/', 'https://pay.iotec.io', ' https://pay.iotec.io/api/ '] as $baseUrl) {
            $this->fakeIotec('Pending');
            $gateway = $this->gateway();
            $gateway->update(['settings' => ['country' => 'UG', 'base_url' => $baseUrl]]);

            $result = app(PaymentGatewayManager::class)->initializeDonation($this->donation($gateway), $gateway->fresh());

            $this->assertSame('pending', $result['status'], $baseUrl);
            Http::assertSent(fn (Request $request) => $request->url() === 'https://pay.iotec.io/api/collections/collect');
            Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'collect/collections'));
        }
    }

    public function test_members_can_type_their_number_any_way(): void
    {
        $this->fakeIotec('Pending');
        $gateway = $this->gateway();
        $member = User::factory()->create();

        foreach (['0772 123 456', '772123456', '+256 772-123456', '00256772123456', '+256 0772 123456'] as $typed) {
            $this->actingAs($member)->post(route('youth.donations.store'), [
                'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'donor_phone' => $typed,
            ])->assertSessionHasNoErrors();
            $this->assertSame('256772123456', Donation::query()->latest('id')->value('donor_phone'), $typed);
        }
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/collections/collect') && $request['payer'] === '256772123456');

        // A number that cannot be a Ugandan mobile is caught on the form, before anything is sent.
        $before = Donation::query()->count();
        $this->actingAs($member)->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'donor_phone' => '077212345',
        ])->assertSessionHasErrors('donor_phone');
        $this->assertSame($before, Donation::query()->count());
    }

    public function test_airtel_gets_the_number_without_the_country_code(): void
    {
        Http::fake([
            '*/auth/oauth2/token' => Http::response(['access_token' => 'airtel-token', 'expires_in' => 180]),
            '*' => Http::response(['status' => ['success' => true], 'data' => ['transaction' => ['id' => 'A1', 'status' => 'TIP']]]),
        ]);

        $airtel = PaymentGateway::create([
            'name' => 'Airtel', 'slug' => 'airtel-'.Str::lower(Str::random(5)), 'provider' => 'airtel_money', 'currency' => 'UGX',
            'credentials' => ['client_id' => 'c', 'client_secret' => 's'],
            'settings' => ['country' => 'UG', 'base_url' => 'https://openapi.airtel.africa'], 'is_test_mode' => false, 'is_enabled' => true,
        ]);
        try {
            app(PaymentGatewayManager::class)->initializeDonation($this->donation($airtel), $airtel);
        } catch (\Throwable) {
            // Only the request body matters here.
        }
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/merchant/v1/payments') && $request['subscriber']['msisdn'] === '772123456');
    }

    public function test_test_mode_uses_iotec_test_currency(): void
    {
        $this->fakeIotec('Pending');
        $gateway = $this->gateway(testMode: true);

        app(PaymentGatewayManager::class)->initializeDonation($this->donation($gateway), $gateway);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/collections/collect') && $request['currency'] === 'ITX');
    }

    public function test_status_is_read_back_by_the_donation_reference(): void
    {
        $this->fakeIotec('Success');
        $gateway = $this->gateway();
        $donation = $this->donation($gateway);

        $status = app(PaymentGatewayManager::class)->queryDonationStatus($donation, $gateway);

        $this->assertSame('successful', $status['status']);
        $this->assertSame('MTN-998877', $status['transaction_id']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://pay.iotec.io/api/collections/external-id/'.$donation->reference);
    }

    public function test_callback_is_verified_with_iotec_before_the_gift_is_marked_paid(): void
    {
        $this->fakeIotec('Success');
        $gateway = $this->gateway();
        $donation = $this->donation($gateway);

        // The callback claims success; the platform still asks ioTec before trusting it.
        $this->postJson('/api/v1/payments/webhooks/'.$gateway->slug, [
            'id' => 'iotec-collection-1',
            'externalId' => $donation->reference,
            'status' => 'Success',
        ])->assertOk();

        $donation->refresh();
        $this->assertSame('successful', $donation->status);
        $this->assertNotNull($donation->receipt_number);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/collections/external-id/'));
    }

    public function test_forged_callback_cannot_mark_a_pending_gift_as_paid(): void
    {
        $this->fakeIotec('Pending');
        $gateway = $this->gateway();
        $donation = $this->donation($gateway);

        $this->postJson('/api/v1/payments/webhooks/'.$gateway->slug, [
            'externalId' => $donation->reference,
            'status' => 'Success',
        ])->assertOk();

        $this->assertSame('pending', $donation->refresh()->status);
    }

    public function test_callback_reaches_the_gateway_by_provider_name_and_without_the_api_prefix(): void
    {
        $this->fakeIotec('Success');
        $gateway = $this->gateway();

        // "…/webhooks/iotec" used to answer 404 when the gateway slug was "iotec-pay-…".
        $first = $this->donation($gateway);
        $this->postJson('/api/v1/payments/webhooks/iotec', ['externalId' => $first->reference, 'status' => 'Success'])->assertOk();
        $this->assertSame('successful', $first->refresh()->status);

        $second = $this->donation($gateway);
        $this->postJson('/payments/webhooks/'.$gateway->slug, ['externalId' => $second->reference, 'status' => 'Success'])->assertOk();
        $this->assertSame('successful', $second->refresh()->status);
    }

    public function test_iotec_test_callback_and_browser_checks_get_a_friendly_answer(): void
    {
        $gateway = $this->gateway();

        // ioTec's test sends a sample transaction that is not one of our gifts: accepted, nothing changes.
        $this->postJson('/api/v1/payments/webhooks/'.$gateway->slug, ['id' => 'sample', 'externalId' => 'not-a-gift', 'status' => 'Success'])
            ->assertStatus(202)->assertJsonPath('success', true);
        $this->getJson('/api/v1/payments/webhooks/'.$gateway->slug)->assertOk()->assertJsonPath('success', true);
        $this->getJson('/payments/webhooks/iotec')->assertOk();
    }

    public function test_unknown_or_disabled_gateways_still_answer_404_with_a_hint(): void
    {
        $gateway = $this->gateway();
        $gateway->update(['is_enabled' => false]);

        $this->postJson('/api/v1/payments/webhooks/'.$gateway->slug, ['externalId' => 'x'])
            ->assertNotFound()->assertJsonPath('success', false);
        $this->postJson('/api/v1/payments/webhooks/nothing-here', [])->assertNotFound();
    }

    public function test_an_empty_refusal_from_iotec_names_the_http_status_for_admins(): void
    {
        Http::fake([
            'https://id.iotec.io/connect/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 300]),
            'https://pay.iotec.io/api/collections/collect' => Http::response('', 403),
        ]);
        $gateway = $this->gateway();

        try {
            app(PaymentGatewayManager::class)->initializeDonation($this->donation($gateway), $gateway);
            $this->fail('Expected ioTec to refuse the payment.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 403', $e->getMessage());
            $this->assertStringContainsString('Wallet ID belongs to this Client ID', $e->getMessage());
            // Members are not told to check their phone number for a setup problem.
            $this->assertStringContainsString('not working at the moment', \App\Services\Payments\PaymentStartError::forMember($e)['message']);
        }
    }

    public function test_iotec_validation_messages_are_kept_for_admins(): void
    {
        Http::fake([
            'https://id.iotec.io/connect/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 300]),
            'https://pay.iotec.io/api/collections/collect' => Http::response(['title' => 'One or more validation errors occurred.', 'errors' => ['Payer' => ['Invalid phone number']]], 400),
        ]);
        $gateway = $this->gateway();

        try {
            app(PaymentGatewayManager::class)->initializeDonation($this->donation($gateway), $gateway);
            $this->fail('Expected ioTec to refuse the payment.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 400', $e->getMessage());
            $this->assertStringContainsString('Invalid phone number', $e->getMessage());
            $this->assertStringContainsString('Check the phone number', \App\Services\Payments\PaymentStartError::forMember($e)['message']);
        }
    }

    public function test_iotec_needs_a_phone_number(): void
    {
        $this->assertTrue(PaymentGatewayManager::needsPhone('iotec'));
        $this->assertTrue(PaymentGatewayManager::verifiesStatus('iotec'));
    }

    public function test_admin_can_add_an_iotec_gateway_with_encrypted_wallet_credentials(): void
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.payment-gateways.index'))
            ->assertOk()->assertSee('ioTec Pay (aggregator: MTN + Airtel)')->assertSee('ioTec wallet ID');

        $this->actingAs($admin)->post(route('admin.payment-gateways.store'), [
            'name' => 'ioTec Pay',
            'provider' => 'iotec',
            'currency' => 'UGX',
            'country' => 'UG',
            'client_id' => 'client-123',
            'client_secret' => 'secret-456',
            'wallet_id' => self::WALLET,
            'charges_category' => 'ChargeCustomer',
            'is_enabled' => '1',
        ])->assertSessionHasNoErrors();

        $gateway = PaymentGateway::query()->where('slug', 'iotec-pay')->firstOrFail();
        $this->assertSame('iotec', $gateway->provider);
        $this->assertSame(self::WALLET, $gateway->credentials['wallet_id']);
        $this->assertSame('ChargeCustomer', $gateway->settings['charges_category']);
        $this->assertStringNotContainsString(self::WALLET, (string) $gateway->getRawOriginal('credentials'));
    }

    private function fakeIotec(string $status): void
    {
        Http::fake([
            'https://id.iotec.io/connect/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 300, 'token_type' => 'Bearer']),
            'https://pay.iotec.io/api/collections/collect' => Http::response(['id' => 'iotec-collection-1', 'status' => 'Pending', 'statusMessage' => 'Pending']),
            'https://pay.iotec.io/api/collections/external-id/*' => Http::response([
                'id' => 'iotec-collection-1',
                'status' => $status,
                'vendorTransactionId' => $status === 'Success' ? 'MTN-998877' : null,
            ]),
        ]);
    }

    private function gateway(bool $testMode = false): PaymentGateway
    {
        return PaymentGateway::create([
            'name' => 'ioTec Pay',
            'slug' => 'iotec-pay-'.Str::lower(Str::random(5)),
            'provider' => 'iotec',
            'currency' => 'UGX',
            'credentials' => ['client_id' => 'client-123', 'client_secret' => 'secret-456', 'wallet_id' => self::WALLET],
            'settings' => ['country' => 'UG'],
            'is_test_mode' => $testMode,
            'is_enabled' => true,
        ]);
    }

    private function donation(PaymentGateway $gateway): Donation
    {
        return Donation::create([
            'reference' => (string) Str::uuid(),
            'payment_gateway_id' => $gateway->id,
            'amount' => 20000,
            'currency' => 'UGX',
            'status' => 'pending',
            'is_anonymous' => false,
            'donor_name' => 'Test Giver',
            'donor_phone' => '0772123456',
        ]);
    }
}
