<?php

declare(strict_types=1);

namespace App\Services\Payments\Drivers;

use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\StatusAwarePaymentDriver;

/**
 * A pretend gateway for checking the giving flow without real money. Only admins
 * can see it. Each payment ends straight away with the outcome the admin chose:
 * "test_successful" (never counted as money raised) or "failed".
 */
final class TestGatewayDriver implements StatusAwarePaymentDriver
{
    public const OUTCOMES = [
        'success' => 'Every test payment succeeds',
        'failed' => 'Every test payment fails',
    ];

    public function initialize(Donation $donation, PaymentGateway $gateway): array
    {
        $succeeds = $this->outcome($gateway) === 'success';
        $donation->forceFill([
            'status' => $succeeds ? 'test_successful' : 'failed',
            'external_transaction_id' => 'TEST-'.strtoupper(substr((string) $donation->reference, 0, 8)),
            'paid_at' => $succeeds ? now() : null,
            'receipt_number' => $succeeds ? 'TEST-RCP-'.now()->format('Ymd').'-'.str_pad((string) $donation->id, 7, '0', STR_PAD_LEFT) : null,
        ])->save();

        return [
            'status' => $donation->status,
            'provider_reference' => $donation->external_transaction_id,
            'provider_response' => ['test' => true, 'outcome' => $donation->status],
            'message' => $succeeds
                ? 'Test payment succeeded. No money was taken, and it is not counted as money raised.'
                : 'Test payment failed, as this test gateway is set to fail. No money was taken.',
        ];
    }

    public function queryStatus(Donation $donation, PaymentGateway $gateway): array
    {
        return [
            'status' => $donation->status,
            'transaction_id' => $donation->external_transaction_id,
            'provider_response' => ['test' => true, 'outcome' => $donation->status],
        ];
    }

    private function outcome(PaymentGateway $gateway): string
    {
        $outcome = ($gateway->settings ?? [])['test_outcome'] ?? 'success';

        return array_key_exists($outcome, self::OUTCOMES) ? $outcome : 'success';
    }
}
