<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Services\Auth\PhoneNumber;

/** Finds a member account from an email address or phone number typed by an administrator. */
final class MemberLookup
{
    public static function find(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        $phone = app(PhoneNumber::class)->tryNormalise($identifier);

        return User::query()
            ->where('email', strtolower($identifier))
            ->when($phone !== null, fn ($query) => $query->orWhere('phone', $phone))
            ->first();
    }

    /** Guardian consent is required before a teen joins supervised activities. */
    public static function blockedByGuardianConsent(User $user): bool
    {
        return (bool) config('cou_auth.require_guardian_consent') && $user->needsGuardianConsent();
    }
}
