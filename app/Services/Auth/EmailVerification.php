<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Validation\ValidationException;

/** Proves a member controls their email address with a six-digit code. */
final class EmailVerification
{
    public const PURPOSE = 'email_verification';

    public function __construct(
        private readonly VerificationService $codes,
        private readonly AuditService $audit,
    ) {}

    public function send(User $user): void
    {
        if (blank($user->email)) {
            throw ValidationException::withMessages(['email' => ['Your account has no email address. Verify with your mobile number instead.']]);
        }

        $this->codes->ensureCanSend($user, self::PURPOSE);
        $this->codes->issue($user, self::PURPOSE);
    }

    public function confirm(User $user, string $code): void
    {
        // The code only works for the address it was sent to.
        $this->codes->verify($user, self::PURPOSE, $code, (string) $user->email);

        $user->forceFill(['email_verified_at' => now()])->save();

        $this->audit->log('email.verified', 'identity', $user, ['email_verified_at' => null], ['email' => $user->email], $user->id);
    }
}
