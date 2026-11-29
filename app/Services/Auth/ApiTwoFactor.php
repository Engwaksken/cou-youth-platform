<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Two-step sign-in for the mobile API. A correct password for a leader or
 * admin returns a short-lived encrypted challenge instead of a token; the app
 * exchanges the challenge plus the SMS (or email) code for the token.
 */
final class ApiTwoFactor
{
    private const PURPOSE = 'two_factor';

    private const TTL_SECONDS = 600;

    public function __construct(private readonly VerificationService $codes) {}

    /** @return array{two_factor_required: true, challenge: string, channel: string, expires_in: int} */
    public function start(User $user, string $deviceName): array
    {
        $this->sendCode($user);

        return [
            'two_factor_required' => true,
            'challenge' => Crypt::encryptString(json_encode([
                'uid' => $user->id,
                'device' => $deviceName,
                'exp' => time() + self::TTL_SECONDS,
            ], JSON_THROW_ON_ERROR)),
            'channel' => $user->hasVerifiedPhone() ? 'sms' : 'email',
            'expires_in' => self::TTL_SECONDS,
        ];
    }

    /** @return array{0: User, 1: string} the user and the device name */
    public function complete(string $challenge, string $code): array
    {
        [$user, $device] = $this->open($challenge);
        $destination = $user->hasVerifiedPhone() ? (string) $user->phone : (string) $user->email;
        $this->codes->verify($user, self::PURPOSE, $code, $destination);

        return [$user, $device];
    }

    public function resend(string $challenge): void
    {
        [$user] = $this->open($challenge);
        $this->sendCode($user);
    }

    private function sendCode(User $user): void
    {
        if ($user->hasVerifiedPhone()) {
            $this->codes->issueSms($user, self::PURPOSE, (string) $user->phone);
        } else {
            $this->codes->issue($user, self::PURPOSE, (int) config('cou_auth.otp.sms_minutes', 5));
        }
    }

    /** @return array{0: User, 1: string} */
    private function open(string $challenge): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($challenge), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $payload = null;
        }

        $user = is_array($payload) && ($payload['exp'] ?? 0) >= time()
            ? User::query()->find((int) ($payload['uid'] ?? 0))
            : null;

        if (! $user) {
            throw ValidationException::withMessages([
                'challenge' => ['Your sign-in session expired. Please sign in again.'],
            ]);
        }

        return [$user, (string) ($payload['device'] ?? 'mobile')];
    }
}
