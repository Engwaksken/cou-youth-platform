<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Youth accounts must verify a mobile number by SMS OTP (concept 8.1). */
final class EnsurePhoneVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('cou_auth.require_phone_verification') || ! $user || $user->hasVerifiedPhone() || $user->hasCmsAccess()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Verify your mobile number to continue.',
                'code' => 'phone_unverified',
            ], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('phone.verify');
    }
}
