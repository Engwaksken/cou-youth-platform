<?php

declare(strict_types=1);

namespace App\Services\Payments\Drivers;

use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\StatusAwarePaymentDriver;
use App\Services\Payments\DonationStatusUpdater;
use Illuminate\Http\Client\PendingRequest;
use App\Services\Payments\PhoneNumberNormalizer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A provider the platform has no built-in driver for: it posts the donation to an
 * initialise URL and, when a status URL is set, reads the payment status back.
 */
class ConfigurableHttpDriver implements StatusAwarePaymentDriver
{
    public function __construct(private readonly DonationStatusUpdater $statuses) {}

    public function initialize(Donation $donation, PaymentGateway $gateway): array
    {
        $settings = $gateway->settings ?? [];
        $url = (string) Arr::get($settings, 'initialize_url', '');
        if ($url === '') {
            throw new RuntimeException('Payment provider initialise URL is not configured.');
        }

        $payload = [
            'reference' => $donation->reference,
            'amount' => (float) $donation->amount,
            'currency' => $donation->currency,
            'callback_url' => Arr::get($settings, 'callback_url'),
            'webhook_url' => Arr::get($settings, 'webhook_url'),
            // Where the provider sends the member back after card / bank payment.
            'return_url' => $returnUrl = (Arr::get($settings, 'return_url') ?: ($donation->user_id ? route('youth.donations.return', $donation->reference) : null)),
            'redirect_url' => $returnUrl,
            'customer' => [
                'name' => $donation->donor_name,
                'email' => $donation->donor_email,
                'phone' => PhoneNumberNormalizer::forProvider($donation->donor_phone, $settings),
            ],
            'metadata' => ['donation_id' => $donation->id, 'campaign_id' => $donation->campaign_id],
        ];

        $response = $this->client($gateway)->post($url, $payload);
        if (! $response->successful()) {
            throw new RuntimeException('Payment provider could not initialise the transaction.');
        }
        $body = $response->json();

        return [
            'reference' => $donation->reference,
            'status' => 'pending',
            'provider' => $gateway->provider,
            'checkout_url' => Arr::get($body, 'checkout_url') ?? Arr::get($body, 'data.checkout_url'),
            'provider_reference' => Arr::get($body, 'reference') ?? Arr::get($body, 'data.reference'),
            'provider_response' => $body,
        ];
    }

    /**
     * GET the status URL. "{reference}" in the URL is replaced with the donation
     * reference; without it, ?reference=… is added.
     */
    public function queryStatus(Donation $donation, PaymentGateway $gateway): array
    {
        $url = self::statusUrl($gateway, (string) $donation->reference);
        if ($url === null) {
            throw new RuntimeException('Payment provider status URL is not configured.');
        }

        $response = $this->client($gateway)->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('Unable to query the payment status: HTTP '.$response->status());
        }

        $body = (array) $response->json();
        $status = (string) (Arr::get($body, 'status') ?? Arr::get($body, 'data.status') ?? Arr::get($body, 'transaction.status') ?? 'pending');

        return [
            'status' => $this->statuses->normaliseStatus($status),
            'transaction_id' => Arr::get($body, 'transaction_id') ?? Arr::get($body, 'data.transaction_id') ?? Arr::get($body, 'data.id') ?? Arr::get($body, 'id'),
            'provider_response' => $body,
        ];
    }

    public static function statusUrl(PaymentGateway $gateway, string $reference): ?string
    {
        $template = trim((string) Arr::get($gateway->settings ?? [], 'status_url', ''));
        if ($template === '') {
            return null;
        }

        if (str_contains($template, '{reference}')) {
            return str_replace('{reference}', rawurlencode($reference), $template);
        }

        return $template.(str_contains($template, '?') ? '&' : '?').'reference='.rawurlencode($reference);
    }

    private function client(PaymentGateway $gateway): PendingRequest
    {
        $credentials = $gateway->credentials ?? [];

        return Http::timeout((int) Arr::get($gateway->settings ?? [], 'timeout', 30))
            ->withHeaders(array_filter([
                'Authorization' => Arr::get($credentials, 'api_key') ? 'Bearer '.Arr::get($credentials, 'api_key') : null,
                'X-API-Secret' => Arr::get($credentials, 'api_secret'),
                'Accept' => 'application/json',
            ]));
    }
}
