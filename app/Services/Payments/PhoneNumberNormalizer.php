<?php

declare(strict_types=1);

namespace App\Services\Payments;

use InvalidArgumentException;

/**
 * Mobile money numbers typed any common way ("0772 123 456", "772123456", "256772123456",
 * "+256 772-123456", "00256772123456", "+256 0772 123456") become one standard form.
 */
final class PhoneNumberNormalizer
{
    /** Full international digits, e.g. 256772123456 (MTN MoMo, ioTec). */
    public const INTERNATIONAL = 'international';

    /** Without the country code, e.g. 772123456 (Airtel Money's msisdn). */
    public const NATIONAL = 'national';

    /** The local way of writing it, e.g. 0772123456. */
    public const LOCAL = 'local';

    public const FORMATS = [self::INTERNATIONAL, self::NATIONAL, self::LOCAL];

    /** @var array<string, string> country => calling code, for the countries the platform pays in */
    private const CALLING_CODES = ['UG' => '256', 'KE' => '254', 'TZ' => '255', 'RW' => '250'];

    /** Returns the number as international digits, e.g. 256772123456. */
    public function normalise(string $phone, string $country = 'UG'): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';

        if ($digits === '') {
            throw new InvalidArgumentException('Enter the Mobile Money phone number to pay from.');
        }

        $country = strtoupper(trim($country)) ?: 'UG';
        $code = self::CALLING_CODES[$country] ?? null;

        // "00" is the international dialling prefix: 00256... is the same as +256...
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if ($code === null) {
            if (strlen($digits) < 8 || strlen($digits) > 15) {
                throw new InvalidArgumentException('The mobile money phone number format is invalid.');
            }

            return $digits;
        }

        $national = str_starts_with($digits, $code) && strlen($digits) > 10 ? substr($digits, strlen($code)) : $digits;
        // Drop the local trunk 0 (0772...), also when people keep it after the country code (+256 0772...).
        $national = ltrim($national, '0');

        if (! preg_match('/^[1-9]\d{8}$/', $national) || ($country === 'UG' && ! str_starts_with($national, '7'))) {
            throw new InvalidArgumentException($country === 'UG'
                ? 'Enter a Ugandan mobile number, for example 0772 123456, 772123456 or 256772123456.'
                : 'The mobile money phone number format is invalid.');
        }

        return $code.$national;
    }

    /** The number in the form a provider expects (see the constants). */
    public function format(string $phone, string $country = 'UG', string $format = self::INTERNATIONAL): string
    {
        $international = $this->normalise($phone, $country);
        $code = self::CALLING_CODES[strtoupper(trim($country)) ?: 'UG'] ?? null;

        if ($code === null || ! in_array($format, [self::NATIONAL, self::LOCAL], true) || ! str_starts_with($international, $code)) {
            return $international;
        }

        $national = substr($international, strlen($code));

        return $format === self::LOCAL ? '0'.$national : $national;
    }

    /**
     * For gateways set up by URL (no built-in driver): the number in the gateway's "phone_format"
     * (international unless set), or as typed when it cannot be read, so the provider can decide.
     */
    public static function forProvider(?string $phone, array $settings): ?string
    {
        if (blank($phone)) {
            return null;
        }

        try {
            return (new self())->format((string) $phone, (string) ($settings['country'] ?? 'UG'), (string) ($settings['phone_format'] ?? self::INTERNATIONAL));
        } catch (InvalidArgumentException) {
            return $phone;
        }
    }

    /** Whether a number can be read, without throwing. */
    public function isValid(?string $phone, string $country = 'UG'): bool
    {
        try {
            $this->normalise((string) $phone, $country);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
