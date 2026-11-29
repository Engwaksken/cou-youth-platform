<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Youth accounts must verify their email address or mobile number with a one-time
 * code before using interactive features (concept 8.1). Registered as "phone.verified"
 * for backwards compatibility with existing routes.
 */
final class EnsurePhoneVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('cou_auth.require_phone_verification') || ! $user || $user->hasVerifiedContact() || $user->hasCmsAccess()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Verify your email address or mobile number to continue.',
                // The code stays "phone_unverified" so released mobile apps keep recognising it.
                'code' => 'phone_unverified',
                'verification_channels' => config('cou_auth.verification.channels'),
                'default_channel' => config('cou_auth.verification.default_channel'),
            ], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('verify.show');
    }
}
