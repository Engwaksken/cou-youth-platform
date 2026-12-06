<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Illuminate\Http\Client\ConnectionException;
use Throwable;

/**
 * Turns the reason a payment could not start into words a member can act on. The full technical
 * reason is kept on the donation for admins ("Why the payment did not start"); members never see
 * provider responses or configuration details.
 */
final class PaymentStartError
{
    public const GENERIC = 'We could not start your payment. Please try again or choose another payment method.';

    /** @return array{field: string, message: string} */
    public static function forMember(Throwable $exception): array
    {
        $reason = strtolower($exception->getMessage());

        return match (true) {
            str_contains($reason, 'phone number is required') => [
                'field' => 'donor_phone',
                'message' => 'Enter the Mobile Money phone number to pay from, for example 0772 123456.',
            ],
            str_contains($reason, 'accepts payments of at least') => [
                'field' => 'amount',
                'message' => 'This payment method needs a larger amount. '.self::sentence($exception->getMessage()),
            ],
            $exception instanceof ConnectionException || str_contains($reason, 'timed out') || str_contains($reason, 'could not resolve host') => [
                'field' => 'payment',
                'message' => 'We could not reach the payment provider just now. Please try again in a few minutes, or choose another payment method.',
            ],
            // ioTec refusing the setup (credentials, wallet, address) is not the member's doing.
            preg_match('/http (401|403|404|405|415)\b/', $reason) === 1 || str_contains($reason, 'had a problem on its side') => [
                'field' => 'payment',
                'message' => 'This payment method is not working at the moment. Please choose another payment method, or pay through your church.',
            ],
            str_contains($reason, 'not configured') || str_contains($reason, 'unable to authenticate') || str_contains($reason, 'access token')
                || str_contains($reason, 'unavailable') || str_contains($reason, 'invalid checkout url') || str_contains($reason, 'insecure checkout url') => [
                'field' => 'payment',
                'message' => 'This payment method is not working at the moment. Please choose another payment method, or pay through your church.',
            ],
            str_contains($reason, 'rejected') || str_contains($reason, 'could not start the payment') || str_contains($reason, 'prompt could not be sent') => [
                'field' => 'payment',
                'message' => 'The payment provider turned down the request. Check the phone number and amount, make sure the number is registered for Mobile Money, then try again.',
            ],
            default => ['field' => 'payment', 'message' => self::GENERIC],
        };
    }

    private static function sentence(string $text): string
    {
        $text = trim($text);

        return str_ends_with($text, '.') ? $text : $text.'.';
    }
}
