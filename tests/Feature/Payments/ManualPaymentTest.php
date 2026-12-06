<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Mail\DonationReceipt;
use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Merchant code / bank transfer: members pay with the details shown, send the transaction ID, an admin confirms. */
final class ManualPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['cou_auth.admin_two_factor' => false, 'cou_auth.step_up.enabled' => false]);
        $this->member = User::factory()->create(['email' => 'giver@example.org', 'name' => 'Grace Giver']);
    }

    public function test_admin_adds_a_merchant_code_and_bank_account_gateway(): void
    {
        $this->actingAs($this->admin())->post(route('admin.payment-gateways.store'), [
            'name' => 'MoMoPay & bank', 'provider' => 'manual', 'slug' => 'momopay-bank', 'currency' => 'UGX', 'is_enabled' => 1,
            'merchant_network' => 'MTN MoMoPay', 'merchant_code' => '123456', 'merchant_name' => 'COU Youth Ministry', 'merchant_ussd' => '*165*3*123456#',
            'bank_name' => 'Stanbic Bank Uganda', 'bank_account_name' => 'Church of Uganda Youth Ministry', 'bank_account_number' => '9030012345678',
            'bank_branch' => 'Kampala Road', 'payment_instructions' => 'Use your name as the reason.',
        ])->assertSessionHasNoErrors();

        $settings = PaymentGateway::query()->where('slug', 'momopay-bank')->sole()->settings;
        $this->assertSame('123456', $settings['merchant_code']);
        $this->assertSame('9030012345678', $settings['bank_account_number']);
        $this->assertSame('*165*3*123456#', $settings['merchant_ussd']);
    }

    public function test_a_manual_gateway_needs_a_merchant_code_or_bank_account(): void
    {
        $this->actingAs($this->admin())->post(route('admin.payment-gateways.store'), [
            'name' => 'Empty', 'provider' => 'manual', 'slug' => 'empty', 'currency' => 'UGX', 'is_enabled' => 1,
        ])->assertSessionHasErrors('merchant_code');
    }

    public function test_members_see_the_details_and_must_send_a_transaction_id(): void
    {
        $gateway = $this->manualGateway();

        $this->actingAs($this->member)->get(route('youth.donations'))->assertOk()
            ->assertSee('data-manual-for="'.$gateway->id.'"', false)
            ->assertSee('123456')
            ->assertSee('9030012345678')
            ->assertSee('Stanbic Bank Uganda')
            ->assertSee('tel:*165*3*123456%23', false)
            ->assertSee('name="payer_reference"', false);

        $this->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX',
        ])->assertSessionHasErrors('payer_reference');
        $this->assertSame(0, Donation::query()->count());
    }

    public function test_sending_the_transaction_id_waits_for_confirmation(): void
    {
        $gateway = $this->manualGateway();

        $this->actingAs($this->member)->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'payer_reference' => ' 12345678901 ',
        ])->assertSessionHasNoErrors()->assertSessionHas('payment_watch');

        $donation = Donation::query()->sole();
        $this->assertSame('pending', $donation->status);
        $this->assertSame('12345678901', $donation->external_transaction_id);
        $this->assertTrue($donation->gateway_response['manual']);

        $this->getJson(route('youth.donations.status', $donation))->assertOk()
            ->assertJsonPath('state', 'awaiting')
            ->assertJsonPath('title', 'Payment sent for confirmation')
            ->assertJsonPath('payer_reference', '12345678901');
        $this->get(route('youth.donations'))->assertSee('Awaiting confirmation');
        Mail::assertNothingSent();

        // The same transaction ID cannot be sent twice.
        $this->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'payer_reference' => '12345678901',
        ])->assertSessionHasErrors('payer_reference');
    }

    public function test_admin_confirms_the_payment_and_the_receipt_is_emailed(): void
    {
        $donation = $this->submitted();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.donations.index'))->assertOk()
            ->assertSee('Awaiting confirmation')
            ->assertSee(route('admin.donations.confirm', $donation), false);

        $this->post(route('admin.donations.confirm', $donation), ['external_transaction_id' => '12345678901'])
            ->assertRedirect()->assertSessionHas('success');

        $donation->refresh();
        $this->assertSame('successful', $donation->status);
        $this->assertNotNull($donation->receipt_number);
        $this->assertSame($admin->id, $donation->gateway_response['confirmed_by']);
        Mail::assertSent(DonationReceipt::class, fn (DonationReceipt $mail) => $mail->hasTo('giver@example.org'));

        $this->actingAs($this->member)->getJson(route('youth.donations.status', $donation))->assertJsonPath('state', 'success');
        // Only once.
        $this->actingAs($admin)->post(route('admin.donations.confirm', $donation))->assertStatus(422);
        Mail::assertSent(DonationReceipt::class, 1);
    }

    public function test_admin_rejects_a_payment_not_on_the_statement(): void
    {
        $donation = $this->submitted();

        $this->actingAs($this->admin())->post(route('admin.donations.reject', $donation), ['reason' => 'No payment with this ID on the statement'])
            ->assertRedirect();

        $this->assertSame('failed', $donation->fresh()->status);
        $summary = $this->actingAs($this->member)->getJson(route('youth.donations.status', $donation))->json();
        $this->assertSame('failed', $summary['state']);
        $this->assertSame('Payment not confirmed', $summary['title']);
        $this->assertStringContainsString('No payment with this ID on the statement. If you did pay, contact us', $summary['message']);
        Mail::assertNothingSent();
    }

    public function test_provider_payments_cannot_be_confirmed_by_hand(): void
    {
        $gateway = PaymentGateway::create(['name' => 'ioTec', 'slug' => 'iotec', 'provider' => 'iotec', 'currency' => 'UGX', 'is_enabled' => true, 'is_test_mode' => false]);
        $donation = Donation::create(['reference' => (string) Str::uuid(), 'user_id' => $this->member->id, 'payment_gateway_id' => $gateway->id, 'amount' => 5000, 'currency' => 'UGX', 'status' => 'pending', 'is_anonymous' => false]);

        $this->actingAs($this->admin())->post(route('admin.donations.confirm', $donation))->assertStatus(422);
        $this->assertSame('pending', $donation->fresh()->status);
    }

    public function test_the_app_gets_the_details_and_sends_the_transaction_id(): void
    {
        $gateway = $this->manualGateway();

        $this->getJson('/api/v1/payment-gateways')->assertOk()
            ->assertJsonPath('data.0.needs_reference', true)
            ->assertJsonPath('data.0.payment_details.merchant.code', '123456')
            ->assertJsonPath('data.0.payment_details.bank.account_number', '9030012345678')
            ->assertJsonMissingPath('data.0.settings');

        Sanctum::actingAs($this->member);
        $this->postJson('/api/v1/donations', ['payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('payer_reference');
        $this->postJson('/api/v1/donations', ['payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'payer_reference' => 'TT2612060001'])
            ->assertCreated();
        $this->assertSame('TT2612060001', Donation::query()->sole()->external_transaction_id);
    }

    public function test_admins_who_confirm_payments_are_alerted_when_a_transaction_id_is_sent(): void
    {
        $super = $this->admin();
        $finance = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $finance->id, 'role' => 'finance_admin', 'is_active' => true]);
        $safeguarding = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $safeguarding->id, 'role' => 'safeguarding_officer', 'is_active' => true]);

        $donation = $this->submitted();

        $notification = \App\Models\PlatformNotification::query()->sole();
        $this->assertSame('Payment to confirm: UGX 20,000', $notification->title);
        $this->assertSame('all', $notification->channel);
        $this->assertStringContainsString('12345678901', $notification->body);
        $this->assertStringContainsString('Grace Giver', $notification->body);
        $this->assertStringContainsString('search=12345678901', (string) $notification->action_url);

        $notified = \App\Models\PlatformNotificationReceipt::query()->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame(collect([$super->id, $finance->id])->sort()->values()->all(), $notified);
        $this->assertNotContains($this->member->id, $notified);
        $this->assertNotContains($safeguarding->id, $notified);
        $this->assertSame('pending', $donation->status);
    }

    public function test_the_alert_is_emailed_to_the_admins(): void
    {
        Mail::clearResolvedInstances();
        app()->forgetInstance('mail.manager');
        $finance = User::factory()->create(['email' => 'treasurer@example.org']);
        UserOrganisationRole::query()->create(['user_id' => $finance->id, 'role' => 'finance_admin', 'is_active' => true]);

        $this->submitted();

        $sent = collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages())
            ->filter(fn ($message) => collect($message->getOriginalMessage()->getTo())->contains(fn ($to) => $to->getAddress() === 'treasurer@example.org'));
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Payment to confirm: UGX 20,000', $sent->first()->getOriginalMessage()->getSubject());
        $this->assertStringContainsString('12345678901', $sent->first()->getOriginalMessage()->getHtmlBody());
    }

    public function test_provider_payments_do_not_alert_admins(): void
    {
        $this->admin();
        $gateway = PaymentGateway::create(['name' => 'Test', 'slug' => 'test-gw', 'provider' => 'test', 'currency' => 'UGX', 'settings' => ['test_outcome' => 'success'], 'is_enabled' => true, 'is_test_mode' => true]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('youth.donations.store'), ['payment_gateway_id' => $gateway->id, 'amount' => 5000, 'currency' => 'UGX'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, \App\Models\PlatformNotification::query()->count());
    }

    public function test_donations_page_shows_how_many_payments_await_confirmation(): void
    {
        $donation = $this->submitted();
        $other = Donation::create(['reference' => (string) Str::uuid(), 'user_id' => $this->member->id, 'payment_gateway_id' => PaymentGateway::create(['name' => 'ioTec', 'slug' => 'iotec', 'provider' => 'iotec', 'currency' => 'UGX', 'is_enabled' => true, 'is_test_mode' => false])->id, 'amount' => 7000, 'currency' => 'UGX', 'status' => 'pending', 'is_anonymous' => false, 'receipt_number' => 'OTHER-PENDING']);

        $this->actingAs($this->admin())->get(route('admin.donations.index'))->assertOk()
            ->assertSee('1 payment awaiting confirmation.')
            ->assertSee('Show it');

        $this->get(route('admin.donations.index', ['status' => 'awaiting']))->assertOk()
            ->assertSee('12345678901')
            ->assertDontSee('OTHER-PENDING');

        $this->post(route('admin.donations.confirm', $donation));
        $this->get(route('admin.donations.index'))->assertDontSee('awaiting confirmation.');
    }

    private function submitted(): Donation
    {
        $gateway = $this->manualGateway();
        $this->actingAs($this->member)->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'payer_reference' => '12345678901',
        ])->assertSessionHasNoErrors();

        return Donation::query()->sole();
    }

    private function manualGateway(): PaymentGateway
    {
        return PaymentGateway::create([
            'name' => 'MoMoPay & bank', 'slug' => 'momopay-bank', 'provider' => 'manual', 'currency' => 'UGX',
            'settings' => [
                'merchant_network' => 'MTN MoMoPay', 'merchant_code' => '123456', 'merchant_name' => 'COU Youth Ministry', 'merchant_ussd' => '*165*3*123456#',
                'bank_name' => 'Stanbic Bank Uganda', 'bank_account_name' => 'Church of Uganda Youth Ministry', 'bank_account_number' => '9030012345678',
            ],
            'is_test_mode' => false, 'is_enabled' => true,
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);

        return $admin;
    }
}
