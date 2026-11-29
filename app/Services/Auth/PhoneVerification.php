<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Validation\ValidationException;

/** Proves a user controls a mobile number (concept 8.1). */
final class PhoneVerification
{
    public const PURPOSE = 'phone_verification';

    public function __construct(
        private readonly VerificationService $codes,
        private readonly PhoneNumber $phones,
        private readonly AuditService $audit,
    ) {}

    /** Send a code to the number and return the normalised number. */
    public function send(User $user, string $phone): string
    {
        $normalised = $this->phones->normalise($phone);
        $this->ensureNotTaken($user, $normalised);
        $this->codes->issueSms($user, self::PURPOSE, $normalised);

        return $normalised;
    }

    public function confirm(User $user, string $phone, string $code): void
    {
        $normalised = $this->phones->normalise($phone);
        $this->codes->verify($user, self::PURPOSE, $code, $normalised);
        $this->ensureNotTaken($user, $normalised);

        $before = ['phone' => $user->phone, 'phone_verified_at' => $user->phone_verified_at?->toIso8601String()];
        $user->forceFill(['phone' => $normalised, 'phone_verified_at' => now()])->save();

        $this->audit->log('phone.verified', 'identity', $user, $before, ['phone' => $normalised], $user->id);
    }

    /** One verified account per number, so each person is counted once. */
    private function ensureNotTaken(User $user, string $normalised): void
    {
        $taken = User::query()
            ->where('phone', $normalised)
            ->whereNotNull('phone_verified_at')
            ->whereKeyNot($user->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'phone' => ['This mobile number is already verified on another account.'],
            ]);
        }
    }
}
