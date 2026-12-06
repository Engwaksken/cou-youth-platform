<?php

declare(strict_types=1);

namespace App\Services\Payments\Drivers;

use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\StatusAwarePaymentDriver;
use App\Services\Payments\PhoneNumberNormalizer;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * ioTec Pay: a Ugandan aggregator that collects MTN and Airtel mobile money
 * (and more) into one ioTec wallet.
 *
 * Auth is OAuth2 client credentials; a collection sends a prompt to the payer's
 * phone and stays Pending until they approve (Success) or decline/time out (Failed).
 * The donation reference is sent as externalId, so status can be read back with it.
 */
final class IotecPayDriver implements StatusAwarePaymentDriver
{
    public const DEFAULT_BASE_URL = 'https://pay.iotec.io/api';

    public const DEFAULT_TOKEN_URL = 'https://id.iotec.io/connect/token';

    /** ioTec's smallest accepted collection, in UGX. */
    public const MIN_AMOUNT = 500;

    public function __construct(
        private readonly PhoneNumberNormalizer $phones
    ) {
    }

    public function initialize(Donation $donation, PaymentGateway $gateway): array
    {
        $settings = $gateway->settings ?? [];
        $credentials = $gateway->credentials ?? [];
        $walletId = $this->required($credentials, 'wallet_id', 'ioTec wallet ID');

        if (blank($donation->donor_phone)) {
            throw new RuntimeException('A mobile money phone number is required.');
        }

        if ((float) $donation->amount < self::MIN_AMOUNT) {
            throw new RuntimeException('ioTec Pay accepts payments of at least '.self::MIN_AMOUNT.'.');
        }

        $response = $this->api($gateway)->post($this->baseUrl($settings).'/collections/collect', array_filter([
            'category' => 'MobileMoney',
            'currency' => $this->currency($donation, $gateway),
            'walletId' => $walletId,
            'externalId' => $donation->reference,
            'payer' => $this->phones->format((string) $donation->donor_phone, strtoupper((string) Arr::get($settings, 'country', 'UG')), (string) Arr::get($settings, 'phone_format', PhoneNumberNormalizer::INTERNATIONAL)),
            'payerName' => $donation->is_anonymous ? null : ($donation->donor_name ?: null),
            'amount' => (float) $donation->amount,
            'payerNote' => 'Church of Uganda Youth giving',
            'payeeNote' => 'Gift '.$donation->reference,
            'transactionChargesCategory' => Arr::get($settings, 'charges_category', 'ChargeWallet'),
        ], static fn ($value): bool => $value !== null));

        if (! $response->successful()) {
            throw new RuntimeException('ioTec Pay rejected the payment request: '.$this->describe($response, $gateway));
        }

        $payload = (array) $response->json();
        $status = $this->mapStatus((string) Arr::get($payload, 'status', 'Pending'));

        if ($status === 'failed') {
            throw new RuntimeException('ioTec Pay could not start the payment: '.Arr::get($payload, 'statusMessage', 'failed'));
        }

        return [
            'reference' => $donation->reference,
            'status' => 'pending',
            'provider' => 'iotec',
            'provider_reference' => Arr::get($payload, 'id'),
            'provider_response' => $payload,
            'message' => 'Approve the mobile money prompt on your phone to complete your gift.',
        ];
    }

    public function queryStatus(Donation $donation, PaymentGateway $gateway): array
    {
        $response = $this->api($gateway)
            ->get($this->baseUrl($gateway->settings ?? []).'/collections/external-id/'.rawurlencode((string) $donation->reference));

        if (! $response->successful()) {
            throw new RuntimeException('Unable to query ioTec Pay payment status: '.$this->describe($response, $gateway));
        }

        $payload = (array) $response->json();
        // Some ioTec list endpoints wrap results; take the first match if so.
        if (array_is_list($payload)) {
            $payload = (array) ($payload[0] ?? []);
        }

        return [
            'status' => $this->mapStatus((string) Arr::get($payload, 'status', 'Pending')),
            'transaction_id' => Arr::get($payload, 'vendorTransactionId') ?: Arr::get($payload, 'id'),
            'provider_response' => $payload,
        ];
    }

    /**
     * Why ioTec refused a request, for admins: the HTTP status, what it usually means, and
     * ioTec's own message when it sends one (an empty reply means it never read the request).
     */
    private function describe(Response $response, PaymentGateway $gateway): string
    {
        $status = $response->status();
        $json = (array) $response->json();
        $said = trim((string) (Arr::get($json, 'message') ?? Arr::get($json, 'title') ?? Arr::get($json, 'detail')
            ?? Arr::get($json, 'statusMessage') ?? Arr::get($json, 'error_description') ?? Arr::get($json, 'error') ?? ''));
        $errors = Arr::get($json, 'errors');
        if (is_array($errors) && $errors !== []) {
            $said = trim($said.' '.collect($errors)->flatten()->filter(fn ($e) => is_string($e))->take(3)->implode(' '));
        }
        if ($said === '' && ! $response->json()) {
            $said = mb_substr(trim(strip_tags($response->body())), 0, 200);
        }

        $hint = match (true) {
            $status === 401 => 'ioTec refused the credentials. Check the ioTec Client ID and Client Secret, and that they are for the same environment as the wallet.',
            $status === 403 => 'ioTec credentials are not allowed to collect into this wallet. Check the Wallet ID belongs to this Client ID, and that collections are enabled on the wallet in the ioTec portal.',
            $status === 404 => 'ioTec address not found. Set the Base URL to '.self::DEFAULT_BASE_URL.' (or leave it empty).',
            $status === 405 || $status === 415 => 'ioTec did not accept the request format. Check the Base URL is '.self::DEFAULT_BASE_URL.'.',
            $status === 400 || $status === 422 => 'ioTec found a problem with the payment details'.($gateway->is_test_mode ? ' (Test mode is on, so the ITX test currency was sent: a live wallet refuses it)' : '').'.',
            $status >= 500 => 'ioTec had a problem on its side. Try again later.',
            default => 'Unexpected reply from ioTec.',
        };

        return 'HTTP '.$status.'. '.$hint.($said !== '' ? ' ioTec said: '.$said : ' ioTec sent no details.');
    }

    private function api(PaymentGateway $gateway): PendingRequest
    {
        return $this->client($gateway->settings ?? [])
            ->withToken($this->accessToken($gateway))
            ->acceptJson()
            ->asJson();
    }

    /** Tokens last five minutes; keep each one a little less than that. */
    private function accessToken(PaymentGateway $gateway): string
    {
        $settings = $gateway->settings ?? [];
        $credentials = $gateway->credentials ?? [];
        $clientId = $this->required($credentials, 'client_id', 'ioTec client ID');
        $clientSecret = $this->required($credentials, 'client_secret', 'ioTec client secret');
        $cacheKey = 'iotec_token_'.$gateway->id.'_'.sha1($clientId.'|'.$clientSecret);

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->client($settings)
            ->asForm()
            ->acceptJson()
            ->post((string) Arr::get($settings, 'token_url', self::DEFAULT_TOKEN_URL), [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'grant_type' => 'client_credentials',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to authenticate with ioTec Pay: '.$response->body());
        }

        $token = (string) Arr::get($response->json(), 'access_token', '');
        if ($token === '') {
            throw new RuntimeException('ioTec Pay did not return an access token.');
        }

        $ttl = max(30, (int) Arr::get($response->json(), 'expires_in', 300) - 30);
        Cache::put($cacheKey, $token, now()->addSeconds($ttl));

        return $token;
    }

    private function client(array $settings): PendingRequest
    {
        return Http::timeout((int) Arr::get($settings, 'timeout', 30));
    }

    private function baseUrl(array $settings): string
    {
        $configured = rtrim(trim((string) Arr::get($settings, 'base_url', '')), '/');

        // People often paste a full endpoint ("https://pay.iotec.io/api/collections/collect")
        // or just the site; the driver adds the endpoint paths itself.
        $configured = (string) preg_replace('#/collections(/.*)?$#i', '', $configured);
        if (preg_match('#^https?://pay\.iotec\.io$#i', $configured) === 1) {
            $configured .= '/api';
        }

        return $configured !== '' ? $configured : self::DEFAULT_BASE_URL;
    }

    /** ioTec's test currency is ITX: in test mode no real money moves. */
    private function currency(Donation $donation, PaymentGateway $gateway): string
    {
        return $gateway->is_test_mode ? 'ITX' : strtoupper((string) $donation->currency);
    }

    private function required(array $credentials, string $key, string $label): string
    {
        $value = trim((string) Arr::get($credentials, $key, ''));
        if ($value === '') {
            throw new RuntimeException($label.' is not configured.');
        }

        return $value;
    }

    private function mapStatus(string $status): string
    {
        return match (strtolower($status)) {
            'success', 'successful' => 'successful',
            'failed', 'rejected', 'cancelled', 'rolledback' => 'failed',
            default => 'pending', // Pending, SentToVendor, AwaitingApproval, Scheduled
        };
    }
}
