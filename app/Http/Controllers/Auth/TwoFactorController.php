<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Auth\IdentityConfirmation;
use App\Services\Auth\VerificationService;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "Confirm it is you": the second step of sign-in for leaders and admins, and
 * the step-up check before sensitive actions. Accepts an SMS code (email when
 * no phone is verified) or a passkey (fingerprint, face or device PIN).
 */
final class TwoFactorController extends Controller
{
    public function __construct(
        private readonly IdentityConfirmation $confirmation,
        private readonly VerificationService $codes,
    ) {}

    public function show(Request $request, SmsSender $sms): View|RedirectResponse
    {
        $user = $request->user();
        $confirming = $request->boolean('confirm');

        if (! $confirming && ($this->confirmation->hasPassedTwoFactor($request) || ! $this->confirmation->twoFactorRequiredFor($user))) {
            return redirect()->intended($this->home($user));
        }

        $usesSms = $user->hasVerifiedPhone();

        return view('auth.two-factor', [
            'confirming' => $confirming,
            'hasPasskeys' => $user->hasPasskeysEnabled(),
            'channel' => $usesSms ? 'sms' : 'email',
            'destination' => $usesSms ? $sms->mask((string) $user->phone) : $this->maskEmail((string) $user->email),
            'codeSent' => (bool) $request->session()->get('two_factor.code_sent'),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        $purpose = $this->purpose($request);

        if ($user->hasVerifiedPhone()) {
            $this->codes->issueSms($user, $purpose, (string) $user->phone);
        } else {
            $this->codes->issue($user, $purpose, (int) config('cou_auth.otp.sms_minutes', 5));
        }

        $request->session()->flash('two_factor.code_sent', true);

        return back()->with('status', 'We sent you a 6-digit code.');
    }

    public function verify(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        $purpose = $this->purpose($request);
        $destination = $user->hasVerifiedPhone() ? (string) $user->phone : (string) $user->email;

        try {
            $this->codes->verify($user, $purpose, $data['code'], $destination);
        } catch (ValidationException $exception) {
            $audit->log('two_factor.failed', 'identity', $user, null, ['purpose' => $purpose], $user->id);
            $request->session()->flash('two_factor.code_sent', true);

            throw $exception;
        }

        if (! $this->confirmation->hasPassedTwoFactor($request)) {
            $request->session()->regenerate();
        }
        $this->confirmation->markPassed($request);
        $audit->log($purpose === 'step_up' ? 'step_up.passed' : 'two_factor.passed', 'identity', $user, null, ['method' => 'otp'], $user->id);

        return redirect()->intended($this->home($user));
    }

    private function purpose(Request $request): string
    {
        return $request->boolean('confirm') ? 'step_up' : 'two_factor';
    }

    private function home(User $user): string
    {
        return $user->hasCmsAccess() ? route('admin.dashboard') : route('youth.dashboard');
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 2).str_repeat('*', max(1, mb_strlen($name) - 2)).'@'.$domain;
    }
}
