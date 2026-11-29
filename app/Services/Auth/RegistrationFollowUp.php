<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\GuardianConsent;
use App\Models\User;
use App\Services\Safeguarding\GuardianConsentRequests;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * After sign-up: send the new member a verification code (by email by default,
 * or by SMS when phone is the chosen method) and, for a teen, text the guardian
 * a consent link. A failed message never undoes the sign-up; both screens offer
 * "resend".
 */
final class RegistrationFollowUp
{
    public function __construct(
        private readonly EmailVerification $emails,
        private readonly PhoneVerification $phones,
        private readonly GuardianConsentRequests $guardians,
    ) {}

    /**
     * @return array{code_channel: ?string, phone_code_sent: bool, email_code_sent: bool, phone: ?string, guardian_sms_sent: bool}
     */
    public function run(User $user, ?string $phone): array
    {
        $result = ['code_channel' => null, 'phone_code_sent' => false, 'email_code_sent' => false, 'phone' => null, 'guardian_sms_sent' => false];

        // No code is needed when account verification is switched off.
        $channels = config('cou_auth.require_phone_verification')
            ? (array) config('cou_auth.verification.channels', ['email', 'phone'])
            : [];
        $preferred = config('cou_auth.verification.default_channel', 'email');
        $order = array_values(array_unique(array_merge([$preferred], $channels)));

        foreach ($order as $channel) {
            if (! in_array($channel, $channels, true)) {
                continue;
            }

            if ($channel === 'email' && filled($user->email)) {
                try {
                    $this->emails->send($user);
                    $result['email_code_sent'] = true;
                    $result['code_channel'] = 'email';
                    break;
                } catch (\Throwable $exception) {
                    Log::info('Sign-up email code not sent: '.$exception->getMessage());
                }
            }

            if ($channel === 'phone' && $phone) {
                try {
                    $result['phone'] = $this->phones->send($user, $phone);
                    $result['phone_code_sent'] = true;
                    $result['code_channel'] = 'phone';
                    break;
                } catch (ValidationException $exception) {
                    Log::info('Sign-up phone code not sent: '.$exception->getMessage());
                }
            }
        }

        $consent = GuardianConsent::query()->where('user_id', $user->id)->where('status', 'pending')->latest('id')->first();
        if ($consent) {
            try {
                $this->guardians->send($consent);
                $result['guardian_sms_sent'] = true;
            } catch (ValidationException $exception) {
                Log::info('Guardian consent SMS not sent: '.$exception->getMessage());
            }
        }

        return $result;
    }
}
