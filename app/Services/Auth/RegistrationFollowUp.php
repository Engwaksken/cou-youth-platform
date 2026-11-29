<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\GuardianConsent;
use App\Models\User;
use App\Services\Safeguarding\GuardianConsentRequests;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * After sign-up: text the new member a phone verification code and, for a
 * teen, text the guardian a consent link. A failed SMS never undoes the
 * sign-up; both screens offer "resend".
 */
final class RegistrationFollowUp
{
    public function __construct(
        private readonly PhoneVerification $phones,
        private readonly GuardianConsentRequests $guardians,
    ) {}

    /** @return array{phone_code_sent: bool, phone: ?string, guardian_sms_sent: bool} */
    public function run(User $user, ?string $phone): array
    {
        $result = ['phone_code_sent' => false, 'phone' => null, 'guardian_sms_sent' => false];

        if ($phone) {
            try {
                $result['phone'] = $this->phones->send($user, $phone);
                $result['phone_code_sent'] = true;
            } catch (ValidationException $exception) {
                Log::info('Sign-up phone code not sent: '.$exception->getMessage());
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
