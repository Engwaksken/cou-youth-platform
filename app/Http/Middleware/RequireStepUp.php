<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Auth\IdentityConfirmation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive actions need a fresh OTP or passkey check, by default within the
 * last 15 minutes (concept 8.4): exports, role changes, deletions, guardian
 * consent decisions, bulk messages and backups.
 */
final class RequireStepUp
{
    public function __construct(private readonly IdentityConfirmation $confirmation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('cou_auth.step_up.enabled') || ! $request->user() || ! $request->hasSession() || $this->confirmation->isFresh($request)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Confirm it is you before doing this.',
                'code' => 'step_up_required',
                'confirm_url' => route('two-factor.challenge', ['confirm' => 1]),
            ], 423);
        }

        // A GET resumes automatically after confirming; a form returns to the page it came from.
        $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());

        return redirect()->route('two-factor.challenge', ['confirm' => 1])
            ->with('status', 'For your security, confirm it is you, then repeat the action.');
    }
}
