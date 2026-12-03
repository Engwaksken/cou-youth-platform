<?php

declare(strict_types=1);

namespace App\Services\Safeguarding;

use App\Models\GuardianConsent;
use App\Services\Audit\AuditService;
use App\Services\Auth\PhoneNumber;
use App\Services\Auth\VerificationService;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Guardian OTP consent for 13-17s (concept 8.3): the guardian receives an SMS
 * with a link and a code, opens the link, enters the code and confirms.
 */
final class GuardianConsentRequests
{
    public const PURPOSE = 'guardian_consent';

    public function __construct(
        private readonly VerificationService $codes,
        private readonly PhoneNumber $phones,
        private readonly AuditService $audit,
    ) {}

    public function send(GuardianConsent $consent): void
    {
        $consent->loadMissing('user');
        $phone = $this->phones->normalise((string) $consent->guardian_phone, 'guardian_phone');
        $hours = (int) config('cou_auth.otp.guardian_hours', 48);

        if ($consent->user->hasVerifiedPhone() && $consent->user->phone === $phone) {
            throw ValidationException::withMessages([
                'guardian_phone' => ['Your guardian\'s number must be different from your own.'],
            ]);
        }

        $link = $this->link($consent, $hours);
        $firstName = strtok((string) $consent->user->name, ' ') ?: 'A young person';

        $this->codes->issueSms(
            $consent->user,
            self::PURPOSE,
            $phone,
            $hours * 60,
            fn (string $code): string => "COU Youth: {$firstName} joined the Church of Uganda Youth Platform and named you as parent/guardian. "
                ."To give consent, open {$link} and enter code {$code}. If this is not your child, ignore this message.",
        );

        $consent->forceFill(['guardian_phone' => $phone, 'consent_sms_sent_at' => now()])->save();
    }

    public function confirm(GuardianConsent $consent, string $code): void
    {
        $consent->loadMissing('user');
        $this->codes->verify($consent->user, self::PURPOSE, $code, (string) $consent->guardian_phone);

        $consent->forceFill([
            'status' => 'approved',
            'verification_method' => 'guardian_otp',
            'verified_at' => now(),
            'verified_by' => null,
        ])->save();

        $this->audit->log('guardian_consent.confirmed_by_guardian', 'safeguarding', $consent, null, ['status' => 'approved'], $consent->user_id);
    }

    public function decline(GuardianConsent $consent, string $code): void
    {
        $consent->loadMissing('user');
        $this->codes->verify($consent->user, self::PURPOSE, $code, (string) $consent->guardian_phone);

        $consent->forceFill(['status' => 'declined', 'verification_method' => 'guardian_otp', 'verified_at' => now()])->save();

        $this->audit->log('guardian_consent.declined_by_guardian', 'safeguarding', $consent, null, ['status' => 'declined'], $consent->user_id);
    }

    public function link(GuardianConsent $consent, int $hours): string
    {
        return URL::temporarySignedRoute('guardian.consent.show', now()->addHours($hours), ['consent' => $consent->id]);
    }
}
