<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\EmailVerification;
use App\Services\Auth\IdentityConfirmation;
use App\Services\Auth\PhoneNumber;
use App\Services\Auth\PhoneVerification;
use App\Services\Auth\VerificationService;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Account verification (concept 8.1): the member confirms their email address
 * (the default) or their mobile number with a six-digit code.
 */
final class AccountVerificationController extends Controller
{
    /** Session value: ['channel' => 'email'] or ['channel' => 'phone', 'phone' => '2567...']. */
    public const PENDING_KEY = 'verification.pending';

    public function __construct(
        private readonly EmailVerification $email,
        private readonly PhoneVerification $phone,
        private readonly IdentityConfirmation $confirmation,
    ) {}

    public function show(Request $request, VerificationService $codes, SmsSender $sms): View|RedirectResponse
    {
        $user = $request->user();
        $pending = $this->pending($request);
        $changingPhone = $request->boolean('change');

        if ($user->hasVerifiedContact() && ! $pending && ! $changingPhone && ! $request->filled('method')) {
            return redirect()->intended($this->home($request));
        }

        $channels = (array) config('cou_auth.verification.channels', ['email', 'phone']);
        $method = $changingPhone ? 'phone' : ($pending['channel'] ?? (string) $request->query('method', config('cou_auth.verification.default_channel', 'email')));
        if (! in_array($method, $channels, true)) {
            $method = $channels[0] ?? 'email';
        }
        // Accounts without an email address can only verify by phone.
        if ($method === 'email' && blank($user->email) && in_array('phone', $channels, true)) {
            $method = 'phone';
        }
        if (($pending['channel'] ?? null) !== $method) {
            $pending = null;
        }

        $purpose = $method === 'email' ? EmailVerification::PURPOSE : PhoneVerification::PURPOSE;

        return view('auth.verify', [
            'user' => $user,
            'method' => $method,
            'channels' => $channels,
            'pending' => $pending,
            'maskedDestination' => match (true) {
                $pending === null => null,
                $method === 'email' => self::maskEmail((string) $user->email),
                default => '+'.$sms->mask($pending['phone']),
            },
            'resendIn' => $pending ? $codes->secondsUntilResend($user, $purpose) : 0,
            'changingPhone' => $changingPhone && $user->hasVerifiedPhone(),
        ]);
    }

    public function sendEmail(Request $request): RedirectResponse
    {
        $this->ensureChannel('email');
        $this->email->send($request->user());
        $request->session()->put(self::PENDING_KEY, ['channel' => 'email']);

        return redirect()->route('verify.show', ['method' => 'email'])
            ->with('status', 'We emailed a 6-digit code to '.self::maskEmail((string) $request->user()->email).'.');
    }

    public function verifyEmail(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        if (($this->pending($request)['channel'] ?? null) !== 'email') {
            return redirect()->route('verify.show', ['method' => 'email'])->withErrors(['code' => 'Request a code first.']);
        }

        $this->email->confirm($request->user(), $data['code']);
        $request->session()->forget(self::PENDING_KEY);

        return redirect()->intended($this->home($request))->with('success', 'Your email address is verified.');
    }

    public function sendPhone(Request $request, PhoneNumber $phones): RedirectResponse
    {
        $this->ensureChannel('phone');
        $data = $request->validate(['phone' => ['required', 'string', 'max:40']]);
        $user = $request->user();

        // Replacing an already verified number needs a fresh check (OTP to the old number or a passkey).
        if ($user->hasVerifiedPhone()
            && $phones->normalise($data['phone']) !== $user->phone
            && config('cou_auth.step_up.enabled')
            && ! $this->confirmation->isFresh($request)) {
            $request->session()->put('url.intended', route('verify.show', ['change' => 1]));

            return redirect()->route('two-factor.challenge', ['confirm' => 1])
                ->with('status', 'To change your number, first confirm it is you.');
        }

        $normalised = $this->phone->send($user, $data['phone']);
        $request->session()->put(self::PENDING_KEY, ['channel' => 'phone', 'phone' => $normalised]);

        return redirect()->route('verify.show', ['method' => 'phone'])->with('status', 'We sent a 6-digit code by SMS.');
    }

    public function verifyPhone(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $pending = $this->pending($request);

        if (($pending['channel'] ?? null) !== 'phone' || empty($pending['phone'])) {
            return redirect()->route('verify.show', ['method' => 'phone'])->withErrors(['phone' => 'Enter your mobile number first.']);
        }

        $this->phone->confirm($request->user(), $pending['phone'], $data['code']);
        $request->session()->forget(self::PENDING_KEY);

        return redirect()->intended($this->home($request))->with('success', 'Your mobile number is verified.');
    }

    /** Start again: a different number, or switch between email and phone. */
    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING_KEY);
        $method = in_array($request->input('method'), ['email', 'phone'], true) ? $request->input('method') : null;

        return redirect()->route('verify.show', array_filter(['method' => $method, 'change' => $request->boolean('change') ? 1 : null]));
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($local, 0, min(2, max(1, mb_strlen($local) - 1)));

        return $visible.str_repeat('*', max(3, mb_strlen($local) - mb_strlen($visible))).($domain !== '' ? '@'.$domain : '');
    }

    /** @return array{channel: string, phone?: string}|null */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING_KEY);

        return is_array($pending) && in_array($pending['channel'] ?? null, ['email', 'phone'], true) ? $pending : null;
    }

    private function ensureChannel(string $channel): void
    {
        abort_unless(in_array($channel, (array) config('cou_auth.verification.channels', ['email', 'phone']), true), 404);
    }

    private function home(Request $request): string
    {
        return $request->user()->hasCmsAccess() ? route('admin.dashboard') : route('youth.dashboard');
    }
}
