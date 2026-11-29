<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Services\Audit\AuditService;
use App\Services\Auth\IdentityConfirmation;
use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse;

final class PasskeyConfirmationRedirect implements PasskeyConfirmationResponse
{
    public function toResponse($request)
    {
        app(IdentityConfirmation::class)->markPassed($request);
        $user = $request->user();
        app(AuditService::class)->log('step_up.passed', 'identity', $user, null, ['method' => 'passkey'], $user?->id);

        $fallback = $user?->hasCmsAccess() ? route('admin.dashboard') : route('youth.dashboard');
        $target = redirect()->intended($fallback)->getTargetUrl();

        return $request->wantsJson() ? new JsonResponse(['redirect' => $target]) : redirect($target);
    }
}
