<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Teens stay in limited mode (devotions, Bible, news, media) until a guardian
 * confirms consent (concept 8.3). This guards groups, events, prayer posts,
 * payments and other interactive features.
 */
final class EnsureGuardianConsent
{
    public const MESSAGE = 'This feature opens once your parent or guardian confirms consent. Ask them to reply to the SMS we sent.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('cou_auth.require_guardian_consent') || ! $user || ! $user->needsGuardianConsent()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE, 'code' => 'guardian_consent_required'], 403);
        }

        return back()->with('error', self::MESSAGE)->withErrors(['guardian_consent' => self::MESSAGE]);
    }
}
