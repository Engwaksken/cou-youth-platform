<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Session state for two-step sign-in and step-up checks.
 *
 * A passed OTP or passkey check both completes two-step sign-in and counts as
 * a fresh confirmation, stored under Laravel's own password-confirmation key
 * so the passkey package's confirmation route sets it too.
 */
final class IdentityConfirmation
{
    public const TWO_FACTOR_KEY = 'auth.two_factor_at';

    public const CONFIRMED_KEY = 'auth.password_confirmed_at';

    public function markPassed(Request $request): void
    {
        $request->session()->put(self::TWO_FACTOR_KEY, now()->getTimestamp());
        $request->session()->put(self::CONFIRMED_KEY, now()->getTimestamp());
    }

    public function hasPassedTwoFactor(Request $request): bool
    {
        return $request->session()->has(self::TWO_FACTOR_KEY);
    }

    public function isFresh(Request $request): bool
    {
        $confirmedAt = (int) $request->session()->get(self::CONFIRMED_KEY, 0);

        return $confirmedAt > 0 && (now()->getTimestamp() - $confirmedAt) <= $this->stepUpSeconds();
    }

    public function stepUpSeconds(): int
    {
        return max(1, (int) config('cou_auth.step_up.minutes', 15)) * 60;
    }

    /**
     * For actions that only sometimes need a step-up (e.g. publishing official
     * content): a redirect to the confirm page when the last check is stale.
     */
    public function stepUpRedirect(Request $request): ?RedirectResponse
    {
        if (! config('cou_auth.step_up.enabled') || $this->isFresh($request)) {
            return null;
        }

        $request->session()->put('url.intended', url()->previous());
        $request->flashExcept(['_token', '_method']);

        return redirect()->route('two-factor.challenge', ['confirm' => 1])
            ->with('status', 'Publishing official Church communication needs a quick check. Confirm it is you, then save again.');
    }

    public function twoFactorRequiredFor(?User $user): bool
    {
        return (bool) config('cou_auth.admin_two_factor') && $user !== null && $user->hasCmsAccess();
    }
}
