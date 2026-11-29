<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Services\Audit\AuditService;
use App\Services\Auth\IdentityConfirmation;
use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;

/**
 * A passkey check requires user verification (fingerprint, face or device
 * PIN) on a device the user holds, so it satisfies two-step sign-in and
 * step-up on its own.
 */
final class PasskeyLoginRedirect implements PasskeyLoginResponse
{
    public function toResponse($request)
    {
        app(IdentityConfirmation::class)->markPassed($request);
        $user = $request->user();
        app(AuditService::class)->log('two_factor.passed', 'identity', $user, null, ['method' => 'passkey_login'], $user?->id);

        $fallback = $user?->hasCmsAccess() ? route('admin.dashboard') : route('youth.dashboard');
        $target = redirect()->intended($fallback)->getTargetUrl();

        return $request->wantsJson() ? new JsonResponse(['redirect' => $target]) : redirect($target);
    }
}
