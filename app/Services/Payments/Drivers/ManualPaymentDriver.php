<?php

declare(strict_types=1);

namespace App\Services\Payments\Drivers;

use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\StatusAwarePaymentDriver;

/**
 * Merchant code / bank transfer: nothing is sent to a provider. The member has already
 * paid and sent the transaction ID; the gift waits for an admin to confirm it.
 */
final class ManualPaymentDriver implements StatusAwarePaymentDriver
{
    public function initialize(Donation $donation, PaymentGateway $gateway): array
    {
        $response = [
            'manual' => true,
            'payer_reference' => $donation->external_transaction_id,
            'submitted_at' => now()->toIso8601String(),
        ];

        return [
            'reference' => $donation->reference,
            'status' => 'pending',
            'provider' => $gateway->provider,
            'provider_reference' => $donation->external_transaction_id,
            'provider_response' => $response,
            'message' => 'Thank you! Your payment details were sent. We will confirm the payment and email your receipt.',
        ];
    }

    /** Only an admin changes the status, so report it as it is. */
    public function queryStatus(Donation $donation, PaymentGateway $gateway): array
    {
        return [
            'status' => (string) $donation->status,
            'transaction_id' => $donation->external_transaction_id,
            'provider_response' => is_array($donation->gateway_response) ? $donation->gateway_response : null,
        ];
    }
}
