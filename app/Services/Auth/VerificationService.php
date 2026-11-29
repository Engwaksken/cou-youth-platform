<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Branding\BrandingService;
use App\Services\Sms\SmsSender;
use Closure;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

final class VerificationService
{
    public function __construct(
        private readonly BrandingService $branding,
        private readonly SmsSender $sms,
    ) {}

    /** Email a six-digit code to the account's email address. */
    public function issue(User $user, string $purpose, int $minutes = 10): void
    {
        $code = $this->createCode($user, $purpose, 'email', (string) $user->email, $minutes);

        [$subjectLine, $heading, $intro] = $this->copyFor($purpose);
        $brand = $this->branding->data();

        Mail::send('emails.verification-code', compact(
            'user',
            'code',
            'minutes',
            'brand',
            'subjectLine',
            'heading',
            'intro',
        ), function ($message) use ($user, $subjectLine, $brand): void {
            $message->to($user->email, $user->name)
                ->subject($subjectLine)
                ->from(
                    (string) config('mail.from.address'),
                    $brand['short_name'] ?: (string) config('mail.from.name'),
                );
        });
    }

    /**
     * Text a six-digit code to a phone number. The code only verifies for that
     * number. $message receives the code and returns the SMS text.
     *
     * @param  (Closure(string): string)|null  $message
     */
    public function issueSms(User $user, string $purpose, string $phone, ?int $minutes = null, ?Closure $message = null): void
    {
        $this->ensureCanSend($user, $purpose);

        $minutes ??= (int) config('cou_auth.otp.sms_minutes', 5);
        $code = $this->createCode($user, $purpose, 'sms', $phone, $minutes);
        $text = $message ? $message($code) : $this->smsCopy($purpose, $code, $minutes);

        if (! $this->sms->send($phone, $text)) {
            throw ValidationException::withMessages([
                'code' => ['We could not send the SMS just now. Please try again in a minute.'],
            ]);
        }
    }

    /**
     * Check a code. Pass $destination to require that the code was sent to
     * that phone number or email address.
     */
    public function verify(User $user, string $purpose, string $code, ?string $destination = null): void
    {
        $row = VerificationCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        $maxAttempts = (int) config('cou_auth.otp.max_attempts', 5);

        if ($row && $row->attempts >= $maxAttempts) {
            throw ValidationException::withMessages([
                'code' => ['Too many wrong attempts. Please request a new code.'],
            ]);
        }

        $valid = $row
            && ! $row->expires_at->isPast()
            && ($destination === null || hash_equals((string) $row->destination, $destination))
            && Hash::check($code, $row->code_hash);

        if (! $valid) {
            if ($row) {
                $row->increment('attempts');
            }

            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid or expired.'],
            ]);
        }

        $row->update(['used_at' => now()]);
    }

    /** Seconds until another SMS code may be sent for this purpose (0 when allowed). */
    public function secondsUntilResend(User $user, string $purpose): int
    {
        $latest = VerificationCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->latest('id')
            ->value('created_at');

        if (! $latest) {
            return 0;
        }

        $wait = (int) config('cou_auth.otp.resend_seconds', 60);
        $elapsed = (int) abs(now()->diffInSeconds($latest));

        return max(0, $wait - $elapsed);
    }

    /** Throws when a code for this purpose was sent too recently or too often this hour. */
    public function ensureCanSend(User $user, string $purpose): void
    {
        $wait = $this->secondsUntilResend($user, $purpose);
        if ($wait > 0) {
            throw ValidationException::withMessages([
                'code' => ["Please wait {$wait} seconds before requesting another code."],
            ]);
        }

        $sentThisHour = VerificationCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($sentThisHour >= (int) config('cou_auth.otp.max_per_hour', 5)) {
            throw ValidationException::withMessages([
                'code' => ['Too many codes requested. Please try again in an hour.'],
            ]);
        }
    }

    private function createCode(User $user, string $purpose, string $channel, string $destination, int $minutes): string
    {
        // Older unused codes for the same purpose stop working once a new one is sent.
        // They are marked used rather than deleted so the hourly send limit still counts them.
        VerificationCode::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $code = (string) random_int(100000, 999999);

        VerificationCode::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'channel' => $channel,
            'destination' => $destination,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($minutes),
        ]);

        return $code;
    }

    private function smsCopy(string $purpose, string $code, int $minutes): string
    {
        $what = match ($purpose) {
            'phone_verification' => 'to verify your phone',
            'two_factor' => 'to finish signing in',
            'step_up' => 'to confirm this action',
            'login_otp' => 'to sign in',
            'password_reset' => 'to reset your password',
            default => 'to continue',
        };

        return "COU Youth: {$code} is your code {$what}. It expires in {$minutes} minutes. Never share this code with anyone.";
    }

    private function copyFor(string $purpose): array
    {
        return match ($purpose) {
            'password_reset' => [
                'Reset your COU Youth Platform password',
                'Reset your password',
                'Use the verification code below to choose a new password for your youth account.',
            ],
            'login_otp' => [
                'Your COU Youth Platform sign-in code',
                'Your sign-in code',
                'Use the verification code below to securely sign in to your youth account.',
            ],
            'email_verification' => [
                'Verify your COU Youth Platform email',
                'Verify your email address',
                'Use the verification code below to confirm your email address.',
            ],
            'two_factor', 'step_up' => [
                'Your COU Youth Platform security code',
                'Confirm it is you',
                'Use the verification code below to finish signing in or to confirm a sensitive action.',
            ],
            default => [
                'Your COU Youth Platform verification code',
                'Verification code',
                'Use the verification code below to continue securely.',
            ],
        };
    }
}
