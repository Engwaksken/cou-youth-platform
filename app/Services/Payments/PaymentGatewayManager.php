<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\PaymentDriver;
use App\Services\Payments\Contracts\StatusAwarePaymentDriver;
use App\Services\Payments\Drivers\AirtelMoneyDriver;
use App\Services\Payments\Drivers\ConfigurableHttpDriver;
use App\Services\Payments\Drivers\IotecPayDriver;
use App\Services\Payments\Drivers\MtnMomoDriver;
use App\Services\Payments\Drivers\MobileMoneyPromptDriver;
use RuntimeException;

final class PaymentGatewayManager
{
    /**
     * Providers whose callbacks are trusted only after asking the provider for the
     * real status, and whose pending payments the reconcile command re-checks.
     */
    public const STATUS_VERIFIED_PROVIDERS = [
        'mtn_momo', 'mtn', 'mtn_mobile_money',
        'airtel_money', 'airtel', 'airtel_momo',
        'iotec', 'iotec_pay',
    ];

    /** Providers that send a prompt to the payer's phone, so a phone number is required. */
    public const PHONE_PROVIDERS = [
        ...self::STATUS_VERIFIED_PROVIDERS,
        'mobile_money',
    ];

    /** The pretend gateway admins use to check the giving flow without real money. */
    public const TEST_PROVIDER = 'test';

    public static function isTest(?string $provider): bool
    {
        return strtolower((string) $provider) === self::TEST_PROVIDER;
    }

    /**
     * Enabled gateways a user may pay with: test gateways only for admins, so
     * youth never "give" into a pretend gateway.
     */
    public static function availableFor(?\App\Models\User $user): \Illuminate\Database\Eloquent\Builder
    {
        return PaymentGateway::query()
            ->where('is_enabled', true)
            ->when(! $user?->hasCmsAccess(), fn ($query) => $query->where('provider', '!=', self::TEST_PROVIDER));
    }

    public static function verifiesStatus(?string $provider): bool
    {
        return in_array(strtolower((string) $provider), self::STATUS_VERIFIED_PROVIDERS, true);
    }

    /** Generic providers handled by the configurable HTTP driver. */
    public const GENERIC_PROVIDERS = ['flutterwave', 'pesapal', 'stripe', 'paypal', 'http'];

    /** Whether the platform can ask this gateway for a payment's status. */
    public static function supportsStatus(PaymentGateway $gateway): bool
    {
        if (self::verifiesStatus($gateway->provider)) {
            return true;
        }

        return in_array(strtolower((string) $gateway->provider), self::GENERIC_PROVIDERS, true)
            && filled(($gateway->settings ?? [])['status_url'] ?? null);
    }

    public static function needsPhone(?string $provider): bool
    {
        return in_array(strtolower((string) $provider), self::PHONE_PROVIDERS, true);
    }

    /**
     * The payer's number in one standard form (256772123456), whichever way it was typed
     * (0772..., 772..., +256..., 00256...). Mobile money methods reject a number that cannot be read,
     * with a message on the phone field; other methods keep it as typed.
     */
    public static function standardPhone(PaymentGateway $gateway, ?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $country = strtoupper((string) (($gateway->settings ?? [])['country'] ?? 'UG'));
        try {
            return app(PhoneNumberNormalizer::class)->normalise((string) $phone, $country);
        } catch (\InvalidArgumentException $exception) {
            if (! self::needsPhone($gateway->provider)) {
                return trim((string) $phone);
            }

            throw \Illuminate\Validation\ValidationException::withMessages(['donor_phone' => $exception->getMessage()]);
        }
    }

    public function initializeDonation(Donation $donation, PaymentGateway $gateway): array
    {
        if (! $gateway->is_enabled) {
            throw new RuntimeException('Selected payment method is unavailable.');
        }

        return $this->driver($gateway)->initialize($donation, $gateway);
    }

    public function queryDonationStatus(Donation $donation, PaymentGateway $gateway): array
    {
        if (! $gateway->is_enabled) {
            throw new RuntimeException('Selected payment method is unavailable.');
        }

        $driver = $this->driver($gateway);

        if (! $driver instanceof StatusAwarePaymentDriver) {
            throw new RuntimeException('This payment provider does not support transaction status polling.');
        }

        return $driver->queryStatus($donation, $gateway);
    }

    private function driver(PaymentGateway $gateway): PaymentDriver
    {
        return match (strtolower((string) $gateway->provider)) {
            'mtn_momo', 'mtn', 'mtn_mobile_money' => app(MtnMomoDriver::class),
            'airtel_money', 'airtel', 'airtel_momo' => app(AirtelMoneyDriver::class),
            'iotec', 'iotec_pay' => app(IotecPayDriver::class),
            'mobile_money' => app(MobileMoneyPromptDriver::class),
            ManualPayments::PROVIDER => app(\App\Services\Payments\Drivers\ManualPaymentDriver::class),
            self::TEST_PROVIDER => app(\App\Services\Payments\Drivers\TestGatewayDriver::class),
            'flutterwave', 'pesapal', 'stripe', 'paypal', 'http' => app(ConfigurableHttpDriver::class),
            default => app(ConfigurableHttpDriver::class),
        };
    }
}
