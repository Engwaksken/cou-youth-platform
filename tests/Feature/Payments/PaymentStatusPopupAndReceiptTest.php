<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Mail\DonationReceipt;
use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Branding\BrandingService;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Payments\DonationReceipts;
use App\Services\Payments\DonationStatusUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** After a payment starts: a popup waits for the PIN, shows success or failure, and a branded receipt is emailed. */
final class PaymentStatusPopupAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->member = User::factory()->create(['email' => 'giver@example.org', 'name' => 'Grace Giver']);
    }

    public function test_starting_a_mobile_money_payment_opens_the_waiting_popup(): void
    {
        $this->fakeIotec('Pending');
        $gateway = $this->iotec();

        $this->actingAs($this->member)->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX', 'donor_phone' => '0772123456',
        ])->assertSessionHasNoErrors()->assertSessionHas('payment_watch', Donation::query()->sole()->id);

        $this->get(route('youth.donations'))->assertOk()
            ->assertSee('id="paymentStatusDialog"', false)
            ->assertSee('data-watch="'.Donation::query()->sole()->id.'"', false);

        $this->getJson(route('youth.donations.status', Donation::query()->sole()))
            ->assertOk()
            ->assertJsonPath('state', 'pending')
            ->assertJsonPath('prompt', true)
            ->assertJsonPath('title', 'Check your phone')
            ->assertJsonPath('amount', 'UGX 20,000');
    }

    public function test_status_check_confirms_success_and_emails_one_branded_receipt(): void
    {
        $gateway = $this->iotec();
        $donation = $this->donation($gateway);
        $this->fakeIotec('Success');

        $this->actingAs($this->member)->getJson(route('youth.donations.status', $donation))
            ->assertOk()
            ->assertJsonPath('state', 'success')
            ->assertJsonPath('title', 'Thank you for your gift!')
            ->assertJsonPath('emailed_to', 'giver@example.org')
            ->assertJsonPath('receipt_url', route('youth.donations.receipt', $donation));

        $donation->refresh();
        $this->assertNotNull($donation->receipt_number);
        $this->assertNotNull($donation->receipt_emailed_at);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/collections/external-id/'));

        // Polling again, or a late callback, does not send a second email.
        $this->getJson(route('youth.donations.status', $donation))->assertJsonPath('state', 'success');
        app(DonationStatusUpdater::class)->apply($donation->fresh(), 'SUCCESS');

        Mail::assertSent(DonationReceipt::class, 1);
        Mail::assertSent(DonationReceipt::class, fn (DonationReceipt $mail) => $mail->hasTo('giver@example.org') && $mail->donation->is($donation));
    }

    public function test_a_declined_prompt_shows_the_failure_reason(): void
    {
        $gateway = $this->iotec();
        $donation = $this->donation($gateway);
        Http::fake([
            'https://id.iotec.io/connect/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 300]),
            'https://pay.iotec.io/api/collections/external-id/*' => Http::response(['id' => 'x', 'status' => 'Failed', 'statusMessage' => 'Insufficient balance']),
        ]);

        $this->actingAs($this->member)->getJson(route('youth.donations.status', $donation))
            ->assertOk()
            ->assertJsonPath('state', 'failed')
            ->assertJsonPath('title', 'Payment not completed')
            ->assertJsonPath('receipt_url', null);
        $this->assertStringContainsString('Insufficient balance. No money was taken.', $this->getJson(route('youth.donations.status', $donation))->json('message'));
        Mail::assertNothingSent();
    }

    public function test_members_only_see_their_own_payments_and_receipts(): void
    {
        $donation = $this->donation($this->iotec(), ['status' => 'successful', 'paid_at' => now(), 'receipt_number' => 'COU-RCP-1']);
        $other = User::factory()->create();

        $this->actingAs($other)->getJson(route('youth.donations.status', $donation))->assertNotFound();
        $this->get(route('youth.donations.receipt', $donation))->assertNotFound();
    }

    public function test_receipt_page_and_pdf(): void
    {
        $donation = $this->donation($this->iotec(), ['status' => 'successful', 'paid_at' => now(), 'receipt_number' => 'COU-RCP-20261206-0000001', 'external_transaction_id' => 'MTN-998877']);

        $this->actingAs($this->member)->get(route('youth.donations.receipt', $donation))->assertOk()
            ->assertSee('Giving receipt')
            ->assertSee('UGX 20,000')
            ->assertSee('COU-RCP-20261206-0000001')
            ->assertSee('MTN-998877')
            ->assertSee('Download PDF');

        $pdf = $this->get(route('youth.donations.receipt', ['donation' => $donation, 'download' => 1]));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $pending = $this->donation($this->iotec());
        $this->get(route('youth.donations.receipt', $pending))->assertNotFound();
    }

    public function test_receipt_page_and_pdf_show_the_uploaded_logo(): void
    {
        Storage::fake('public');
        Cache::flush();
        $path = UploadedFile::fake()->image('logo.png', 120, 120)->store('settings', 'public');
        SiteSetting::set('logo', $path);
        Cache::flush();
        $donation = $this->donation($this->iotec(), ['status' => 'successful', 'paid_at' => now(), 'receipt_number' => 'COU-RCP-LOGO']);

        // The page loads the logo through the app, not as a bare storage path.
        $this->actingAs($this->member)->get(route('youth.donations.receipt', $donation))->assertOk()
            ->assertSee('class="logo" src="'.e(app(BrandingService::class)->logoUrl()).'"', false)
            ->assertDontSee('src="'.$path.'"', false);

        // The PDF embeds it, since DomPDF does not fetch URLs.
        $html = view('receipts.donation', ['forPdf' => true, 'receiptLogo' => app(CertificateTemplates::class)->logoDataUri()]
            + app(DonationReceipts::class)->details($donation))->render();
        $this->assertStringContainsString('class="logo" src="data:image/png;base64,', $html);
    }

    public function test_receipt_email_is_branded_with_the_details_and_a_pdf(): void
    {
        $donation = $this->donation($this->iotec(), ['status' => 'successful', 'paid_at' => now(), 'receipt_number' => 'COU-RCP-20261206-0000009']);
        $mail = new DonationReceipt($donation);

        $mail->assertSeeInHtml('Giving receipt')
            ->assertSeeInHtml('UGX 20,000')
            ->assertSeeInHtml('COU-RCP-20261206-0000009')
            ->assertSeeInHtml('Dear Grace Giver')
            ->assertSeeInHtml('View or print receipt');
        $this->assertStringContainsString('Giving receipt COU-RCP-20261206-0000009', $mail->envelope()->subject);
        $this->assertCount(1, $mail->attachments());
    }

    public function test_test_gateway_payments_get_a_test_receipt_straight_away(): void
    {
        $admin = $this->member;
        \App\Models\UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);
        $gateway = PaymentGateway::create([
            'name' => 'Test gateway', 'slug' => 'test-gw', 'provider' => 'test', 'currency' => 'UGX',
            'settings' => ['test_outcome' => 'success'], 'is_test_mode' => true, 'is_enabled' => true,
        ]);

        $this->actingAs($admin)->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 5000, 'currency' => 'UGX',
        ])->assertSessionHasNoErrors();

        $donation = Donation::query()->sole();
        $this->getJson(route('youth.donations.status', $donation))->assertJsonPath('state', 'success')->assertJsonPath('is_test', true);
        Mail::assertSent(DonationReceipt::class, 1);
        (new DonationReceipt($donation))->assertSeeInHtml('Test receipt')->assertSeeInHtml('no money was taken');
    }

    public function test_card_and_bank_checkouts_come_back_to_the_popup(): void
    {
        $gateway = PaymentGateway::create([
            'name' => 'Card / bank', 'slug' => 'card', 'provider' => 'flutterwave', 'currency' => 'UGX',
            'settings' => ['initialize_url' => 'https://checkout.example.test/init'], 'is_test_mode' => false, 'is_enabled' => true,
        ]);
        Http::fake(['https://checkout.example.test/init' => Http::response(['checkout_url' => 'https://checkout.example.test/pay/abc'])]);

        $this->actingAs($this->member)->post(route('youth.donations.store'), [
            'payment_gateway_id' => $gateway->id, 'amount' => 10000, 'currency' => 'UGX',
        ])->assertRedirect('https://checkout.example.test/pay/abc');

        $donation = Donation::query()->sole();
        Http::assertSent(fn (Request $request) => $request['return_url'] === route('youth.donations.return', $donation->reference)
            && $request['redirect_url'] === $request['return_url']);

        $this->get(route('youth.donations.return', $donation->reference))
            ->assertRedirect(route('youth.donations'))
            ->assertSessionHas('payment_watch', $donation->id);
        $this->getJson(route('youth.donations.status', $donation))->assertJsonPath('state', 'pending')->assertJsonPath('prompt', false);
    }

    public function test_the_app_gets_the_same_popup_summary_from_the_api(): void
    {
        $donation = $this->donation($this->iotec());
        $this->fakeIotec('Success');
        \Laravel\Sanctum\Sanctum::actingAs($this->member);

        $this->postJson('/api/v1/donations/'.$donation->id.'/verify')->assertOk()
            ->assertJsonPath('data.summary.state', 'success')
            ->assertJsonPath('data.summary.title', 'Thank you for your gift!')
            ->assertJsonPath('data.summary.emailed_to', 'giver@example.org');
        Mail::assertSent(DonationReceipt::class, 1);
    }

    private function iotec(): PaymentGateway
    {
        return PaymentGateway::create([
            'name' => 'ioTec Pay', 'slug' => 'iotec-'.Str::lower(Str::random(5)), 'provider' => 'iotec', 'currency' => 'UGX',
            'credentials' => ['client_id' => 'client-123', 'client_secret' => 'secret-456', 'wallet_id' => 'wallet-1'],
            'settings' => ['country' => 'UG'], 'is_test_mode' => false, 'is_enabled' => true,
        ]);
    }

    private function donation(PaymentGateway $gateway, array $overrides = []): Donation
    {
        return Donation::create($overrides + [
            'reference' => (string) Str::uuid(), 'user_id' => $this->member->id, 'payment_gateway_id' => $gateway->id,
            'amount' => 20000, 'currency' => 'UGX', 'status' => 'pending', 'is_anonymous' => false,
            'donor_name' => 'Grace Giver', 'donor_email' => 'giver@example.org', 'donor_phone' => '256772123456',
        ]);
    }

    private function fakeIotec(string $status): void
    {
        Http::fake([
            'https://id.iotec.io/connect/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 300]),
            'https://pay.iotec.io/api/collections/collect' => Http::response(['id' => 'iotec-collection-1', 'status' => 'Pending']),
            'https://pay.iotec.io/api/collections/external-id/*' => Http::response(['id' => 'iotec-collection-1', 'status' => $status, 'vendorTransactionId' => 'MTN-998877']),
        ]);
    }
}
