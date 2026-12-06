<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Donation;
use App\Models\PaymentGateway;
use Illuminate\Validation\ValidationException;

/**
 * Merchant code and bank transfer payments: the member pays outside the platform
 * (MoMoPay / Airtel Pay merchant code, or a bank deposit / transfer) using the details
 * the admin entered on the gateway, then sends the transaction ID. An admin confirms it
 * against the statement, and the receipt is emailed.
 */
final class ManualPayments
{
    public const PROVIDER = 'manual';

    /** Gateway settings shown to members (none of them secret). */
    public const FIELDS = [
        'merchant_network', 'merchant_code', 'merchant_name', 'merchant_ussd',
        'bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch', 'bank_swift',
        'payment_instructions',
    ];

    public static function isManual(?string $provider): bool
    {
        return strtolower((string) $provider) === self::PROVIDER;
    }

    public static function isManualDonation(Donation $donation): bool
    {
        $donation->loadMissing('gateway:id,name,provider');

        return self::isManual($donation->gateway?->provider);
    }

    /**
     * What members need to pay: the merchant code and/or bank account, and any instructions.
     *
     * @return array{merchant: ?array<string, string>, bank: ?array<string, string>, instructions: ?string}
     */
    public static function details(PaymentGateway $gateway): array
    {
        $s = is_array($gateway->settings) ? $gateway->settings : [];
        $get = fn (string $key): ?string => filled($s[$key] ?? null) ? trim((string) $s[$key]) : null;

        $merchant = $get('merchant_code') ? array_filter([
            'network' => $get('merchant_network') ?? 'Mobile Money merchant',
            'code' => $get('merchant_code'),
            'name' => $get('merchant_name'),
            'ussd' => $get('merchant_ussd'),
        ]) : null;

        $bank = $get('bank_account_number') ? array_filter([
            'bank' => $get('bank_name'),
            'account_name' => $get('bank_account_name'),
            'account_number' => $get('bank_account_number'),
            'branch' => $get('bank_branch'),
            'swift' => $get('bank_swift'),
        ]) : null;

        return ['merchant' => $merchant, 'bank' => $bank, 'instructions' => $get('payment_instructions')];
    }

    /** The member's transaction ID, checked: required, and not already sent for this payment method. */
    public static function reference(?string $value, PaymentGateway $gateway): string
    {
        $reference = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
        if ($reference === '') {
            throw ValidationException::withMessages([
                'payer_reference' => 'Enter the transaction ID from your Mobile Money SMS or bank slip, so we can find your payment.',
            ]);
        }
        if (mb_strlen($reference) > 100) {
            throw ValidationException::withMessages(['payer_reference' => 'The transaction ID must not be longer than 100 characters.']);
        }

        $used = Donation::query()
            ->where('payment_gateway_id', $gateway->id)
            ->where('external_transaction_id', $reference)
            ->whereNotIn('status', ['failed', 'cancelled'])
            ->exists();
        if ($used) {
            throw ValidationException::withMessages([
                'payer_reference' => 'This transaction ID has already been sent. If you made another payment, enter its own transaction ID.',
            ]);
        }

        return $reference;
    }
}
