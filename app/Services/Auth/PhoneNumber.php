<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Services\Payments\PhoneNumberNormalizer;
use Illuminate\Validation\ValidationException;

/**
 * Normalises Ugandan mobile numbers to 2567XXXXXXXX for identity checks.
 */
final class PhoneNumber
{
    public function __construct(private readonly PhoneNumberNormalizer $normalizer) {}

    public function normalise(string $phone, string $field = 'phone'): string
    {
        try {
            $normalised = $this->normalizer->normalise($phone);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([$field => ['Enter a valid mobile number, e.g. 0772 123456.']]);
        }

        // Ugandan mobile numbers: 256 + 9 digits starting with 7.
        if (str_starts_with($normalised, '256') && ! preg_match('/^2567\d{8}$/', $normalised)) {
            throw ValidationException::withMessages([$field => ['Enter a valid Ugandan mobile number, e.g. 0772 123456.']]);
        }

        return $normalised;
    }

    /** Normalised form, or null when the value is not a phone number at all. */
    public function tryNormalise(string $value): ?string
    {
        if (str_contains($value, '@') || ! preg_match('/^[\d\s+()\-]{9,20}$/', trim($value))) {
            return null;
        }

        try {
            return $this->normalise($value);
        } catch (ValidationException) {
            return null;
        }
    }
}
