<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What each payment provider needs in the admin form: which fields it uses,
 * what they are called for it, and the provider addresses the platform calls.
 * Fields not listed for a provider are hidden and not submitted.
 */
final class PaymentProviders
{
    /** Fields every provider has. */
    public const COMMON_FIELDS = ['name', 'provider', 'slug', 'currency', 'sort_order', 'timeout', 'is_test_mode', 'is_enabled'];

    private const GENERIC = [
        'fields' => ['initialize_url', 'status_url', 'api_key', 'api_secret', 'callback_url', 'webhook_url', 'webhook_secret'],
        'labels' => ['api_key' => 'API key (sent as a Bearer token)', 'api_secret' => 'API secret (sent as X-API-Secret)'],
        'endpoints' => [],
        'base_urls' => null,
        'verification' => 'Webhooks must carry an X-COU-Signature header: an HMAC-SHA256 of the raw body using the webhook secret. With a status URL, pending gifts are also re-checked every five minutes.',
    ];

    /**
     * @var array<string, array{label: string, fields: list<string>, labels: array<string, string>, endpoints: array<string, string>, base_urls: ?array{test: string, live: string}, verification: string}>
     */
    public const PROVIDERS = [
        'mtn_momo' => [
            'label' => 'MTN MoMo',
            'fields' => ['country', 'target_environment', 'base_url', 'subscription_key', 'api_user', 'api_key', 'callback_url'],
            'labels' => ['api_key' => 'MTN API Key', 'api_user' => 'MTN API User (UUID)', 'subscription_key' => 'Collections subscription key', 'callback_url' => 'Callback URL (sent to MTN with each payment)'],
            'endpoints' => [
                'Sign-in (token)' => '{base}/collection/token/',
                'Start payment (initialise)' => '{base}/collection/v1_0/requesttopay',
                'Payment status' => '{base}/collection/v1_0/requesttopay/{reference}',
            ],
            'base_urls' => ['test' => 'https://sandbox.momodeveloper.mtn.com', 'live' => ''],
            'verification' => 'Callbacks are confirmed by asking MTN for the payment status before a gift is marked paid. Pending gifts are re-checked every five minutes.',
        ],
        'airtel_money' => [
            'label' => 'Airtel Money',
            'fields' => ['country', 'base_url', 'client_id', 'client_secret', 'callback_url'],
            'labels' => ['client_id' => 'Airtel Client ID', 'client_secret' => 'Airtel Client Secret', 'callback_url' => 'Callback URL (set the same in the Airtel portal)'],
            'endpoints' => [
                'Sign-in (token)' => '{base}/auth/oauth2/token',
                'Start payment (initialise)' => '{base}/merchant/v1/payments/',
                'Payment status' => '{base}/standard/v1/payments/{reference}',
            ],
            'base_urls' => ['test' => 'https://openapiuat.airtel.africa', 'live' => 'https://openapi.airtel.africa'],
            'verification' => 'Callbacks are confirmed by asking Airtel for the payment status before a gift is marked paid. Pending gifts are re-checked every five minutes.',
        ],
        'iotec' => [
            'label' => 'ioTec Pay (aggregator: MTN + Airtel)',
            'fields' => ['country', 'base_url', 'client_id', 'client_secret', 'wallet_id', 'charges_category', 'callback_url'],
            'labels' => ['client_id' => 'ioTec Client ID', 'client_secret' => 'ioTec Client Secret', 'callback_url' => 'Callback URL (add the same in the ioTec portal: wallet → Settings → Callback URLs, category Collection)'],
            'endpoints' => [
                'Sign-in (token)' => 'https://id.iotec.io/connect/token',
                'Start payment (initialise)' => '{base}/collections/collect',
                'Payment status' => '{base}/collections/external-id/{reference}',
            ],
            'base_urls' => ['test' => 'https://pay.iotec.io/api', 'live' => 'https://pay.iotec.io/api'],
            'verification' => 'Callbacks are confirmed by asking ioTec for the payment status before a gift is marked paid. Pending gifts are re-checked every five minutes. Test mode uses ioTec\'s ITX test currency.',
        ],
        'manual' => [
            'label' => 'Merchant code / bank transfer (confirmed by an admin)',
            'fields' => ['merchant_network', 'merchant_code', 'merchant_name', 'merchant_ussd', 'bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch', 'bank_swift', 'payment_instructions'],
            'labels' => [],
            'endpoints' => [],
            'base_urls' => null,
            'verification' => 'Nothing is sent to a provider. Members see the merchant code and bank details on the giving form, pay with them, then enter the transaction ID from their SMS or bank slip. The gift shows "Awaiting confirmation" until an admin checks it against the statement and confirms it in Donations; the receipt is then emailed to the member.',
        ],
        'test' => [
            'label' => 'Test gateway (no real money)',
            'fields' => ['test_outcome'],
            'labels' => [],
            'endpoints' => [],
            'base_urls' => null,
            'verification' => 'Nothing is sent to a payment provider. Only admins see this gateway, and every payment ends straight away with the outcome you choose. Successful test payments are marked "Test successful" and never count as money raised.',
        ],
        'flutterwave' => ['label' => 'Flutterwave (via generic HTTP)'] + self::GENERIC,
        'pesapal' => ['label' => 'Pesapal (via generic HTTP)'] + self::GENERIC,
        'http' => ['label' => 'Generic HTTP'] + self::GENERIC,
    ];

    /** Every provider-specific field, so the form can hide the ones a provider does not use. */
    public static function allFields(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (array $p) => $p['fields'], self::PROVIDERS))));
    }

    /** The provider config for the browser, with display labels resolved. */
    public static function forBrowser(): array
    {
        return array_map(fn (array $p) => [
            'fields' => $p['fields'],
            'labels' => $p['labels'],
            'endpoints' => $p['endpoints'],
            'base_urls' => $p['base_urls'],
            'verification' => $p['verification'],
        ], self::PROVIDERS);
    }
}
