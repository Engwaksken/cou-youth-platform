<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\IdentityConfirmation;
use App\Services\Auth\PhoneNumber;
use App\Services\Auth\PhoneVerification;
use App\Services\Auth\VerificationService;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Web flow: enter a mobile number, receive an SMS code, type it in (concept 8.1). */
final class PhoneVerificationController extends Controller
{
    private const PENDING_KEY = 'phone_verification.pending';

    public function __construct(
        private readonly PhoneVerification $verification,
        private readonly IdentityConfirmation $confirmation,
    ) {}

    public function show(Request $request, VerificationService $codes, SmsSender $sms): View|RedirectResponse
    {
        $user = $request->user();
        $pending = $request->session()->get(self::PENDING_KEY);

        if ($user->hasVerifiedPhone() && ! $pending && ! $request->boolean('change')) {
            return redirect()->intended($this->home($request));
        }

        return view('auth.verify-phone', [
            'user' => $user,
            'pending' => $pending,
            'maskedPending' => $pending ? $sms->mask($pending) : null,
            'resendIn' => $pending ? $codes->secondsUntilResend($user, PhoneVerification::PURPOSE) : 0,
            'changing' => $user->hasVerifiedPhone(),
        ]);
    }

    public function send(Request $request, PhoneNumber $phones): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:40']]);
        $user = $request->user();

        // Replacing an already verified number needs a fresh check (OTP to the old number or a passkey).
        if ($user->hasVerifiedPhone()
            && $phones->normalise($data['phone']) !== $user->phone
            && config('cou_auth.step_up.enabled')
            && ! $this->confirmation->isFresh($request)) {
            $request->session()->put('url.intended', route('phone.verify', ['change' => 1]));

            return redirect()->route('two-factor.challenge', ['confirm' => 1])
                ->with('status', 'To change your number, first confirm it is you.');
        }

        $normalised = $this->verification->send($user, $data['phone']);
        $request->session()->put(self::PENDING_KEY, $normalised);

        return redirect()->route('phone.verify')->with('status', 'We sent a 6-digit code by SMS.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $pending = $request->session()->get(self::PENDING_KEY);

        if (! $pending) {
            return redirect()->route('phone.verify')->withErrors(['phone' => 'Enter your mobile number first.']);
        }

        $this->verification->confirm($request->user(), $pending, $data['code']);
        $request->session()->forget(self::PENDING_KEY);

        return redirect()->intended($this->home($request))->with('success', 'Your mobile number is verified.');
    }

    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING_KEY);

        return redirect()->route('phone.verify', ['change' => 1]);
    }

    private function home(Request $request): string
    {
        return $request->user()->hasCmsAccess() ? route('admin.dashboard') : route('youth.dashboard');
    }
}
