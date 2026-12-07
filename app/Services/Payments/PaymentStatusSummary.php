<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Donation;
use Illuminate\Support\Str;

/**
 * What the member sees about a payment after it starts (the website popup and the app):
 * waiting for the PIN, confirmed with a receipt, or not completed and why.
 */
final class PaymentStatusSummary
{
    public static function for(Donation $donation): array
    {
        $donation->loadMissing('gateway:id,name,provider');
        $paid = DonationReceipts::isPaid($donation);
        $failed = in_array($donation->status, ['failed', 'cancelled'], true);
        $kind = $donation->isContribution() ? 'contribution' : ($donation->isTuition() ? 'tuition' : 'gift');
        $email = DonationReceipts::recipient($donation);
        $phone = (string) $donation->donor_phone;
        $isPrompt = $donation->gateway && PaymentGatewayManager::needsPhone((string) $donation->gateway->provider);
        // Merchant code / bank transfer: paid outside, waiting for an admin to confirm it.
        $manual = ManualPayments::isManual($donation->gateway?->provider);
        $awaiting = $manual && ! $paid && ! $failed;
        $reference = (string) $donation->external_transaction_id;

        return [
            'id' => $donation->id,
            'status' => $donation->status,
            'state' => $paid ? 'success' : ($failed ? 'failed' : ($awaiting ? 'awaiting' : 'pending')),
            'manual' => $manual,
            'payer_reference' => $manual && $reference !== '' ? $reference : null,
            'is_test' => $donation->status === 'test_successful',
            'amount' => strtoupper((string) $donation->currency).' '.number_format((float) $donation->amount, 0),
            'method' => $donation->gateway?->name,
            'prompt' => $isPrompt,
            'phone' => $phone !== '' ? $phone : null,
            'title' => match (true) {
                $paid && $donation->status === 'test_successful' => 'Test payment successful',
                $paid => match ($kind) {
                    'contribution' => 'Contribution received',
                    'tuition' => 'Tuition paid',
                    default => 'Thank you for your gift!',
                },
                $donation->status === 'cancelled' => 'Payment cancelled',
                $failed && $manual => 'Payment not confirmed',
                $failed => 'Payment not completed',
                $awaiting => 'Payment sent for confirmation',
                $isPrompt => 'Check your phone',
                default => 'Finish your payment',
            },
            'message' => match (true) {
                $paid => 'Your payment has been confirmed.'.($kind === 'tuition' ? ' If you have finished the course, your certificate is now ready; otherwise it follows when you finish.' : '').($email && DonationReceipts::tracksEmails() ? ' A receipt has been sent to '.$email.'.' : ''),
                $failed => self::failureMessage($donation),
                $awaiting => 'Thank you! We received your transaction ID'.($reference !== '' ? ' ('.$reference.')' : '').'. We will check it against the '
                    .'payment statement and confirm your payment'.($email && DonationReceipts::tracksEmails() ? ', then email your receipt to '.$email : '').'. You can close this window.',
                $isPrompt => 'A payment prompt has been sent to '.($phone !== '' ? $phone : 'your phone').'. Enter your Mobile Money PIN to approve it.',
                default => 'Complete the payment on the provider\'s page (card or bank details). This window updates by itself when it is done.',
            },
            'receipt_number' => $paid ? $donation->receipt_number : null,
            'receipt_url' => $paid ? route('youth.donations.receipt', $donation) : null,
            'emailed_to' => $paid ? $email : null,
        ];
    }

    private static function failureMessage(Donation $donation): string
    {
        $response = is_array($donation->gateway_response) ? $donation->gateway_response : [];
        if (ManualPayments::isManual($donation->gateway?->provider)) {
            $reason = trim((string) ($response['statusMessage'] ?? ''));

            return ($reason !== '' ? rtrim(Str::limit($reason, 180), ' .').'. ' : 'We could not find this payment on the statement. ')
                .'If you did pay, contact us with your transaction ID'.(filled($donation->external_transaction_id) ? ' ('.$donation->external_transaction_id.')' : '').'.';
        }
        if (filled($response['error'] ?? null)) {
            return 'The payment could not be started. No money was taken. Please try again or choose another payment method.';
        }
        foreach (['statusMessage', 'status_message', 'message', 'reason'] as $key) {
            $value = data_get($response, $key);
            if (is_string($value) && trim($value) !== '' && strcasecmp(trim($value), 'failed') !== 0) {
                $reason = rtrim(Str::limit(trim($value), 180), ' .');

                return $reason.'. No money was taken. You can try again.';
            }
        }

        return $donation->status === 'cancelled'
            ? 'The payment was cancelled. No money was taken.'
            : 'The payment was not approved (it may have been declined, timed out, or the balance was too low). No money was taken. You can try again.';
    }
}
