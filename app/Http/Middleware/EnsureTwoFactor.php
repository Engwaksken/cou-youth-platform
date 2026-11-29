<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Auth\IdentityConfirmation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Leaders and administrators must pass a second factor after their password (concept 8.4). */
final class EnsureTwoFactor
{
    public function __construct(private readonly IdentityConfirmation $confirmation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()
            || ! $this->confirmation->twoFactorRequiredFor($request->user())
            || $this->confirmation->hasPassedTwoFactor($request)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Finish two-step sign-in to continue.',
                'code' => 'two_factor_required',
            ], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('two-factor.challenge');
    }
}
