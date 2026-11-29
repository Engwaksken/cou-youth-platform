<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\DeviceCredential;
use App\Services\Audit\AuditService;
use App\Services\Safeguarding\GuardianConsentRequests;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Settings > Security: verified phone, passkeys (fingerprint / face on this
 * device or browser) and phones with biometric sign-in in the mobile app.
 */
final class SecuritySettingsController extends Controller
{
    public function show(Request $request, SmsSender $sms): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasCmsAccess()) {
            return redirect()->to(route('youth.profile').'#security');
        }

        return view('admin.security', [
            'user' => $user,
            'maskedPhone' => $user->phone ? $sms->mask((string) $user->phone) : null,
            'passkeys' => $user->passkeys()->latest()->get(),
            'devices' => $user->deviceCredentials()->latest()->get(),
            'consent' => $user->youthProfile?->age_category === 'teen' ? $user->guardianConsent : null,
        ]);
    }

    public function destroyDevice(Request $request, DeviceCredential $deviceCredential, AuditService $audit): RedirectResponse
    {
        abort_unless($deviceCredential->user_id === $request->user()->id, 404);

        $request->user()->tokens()->where('name', 'device:'.$deviceCredential->uuid)->delete();
        $deviceCredential->delete();
        $audit->log('device_key.removed', 'identity', $deviceCredential, null, ['device' => $deviceCredential->name], $request->user()->id);

        return back()->with('success', 'That phone can no longer sign in with fingerprint or face.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->forceFill(['password' => Hash::make($data['password'])])->save();

        if (! $request->user()->hasCmsAccess()) {
            return redirect()->to(route('youth.profile').'#security')->with('success', 'Your password has been changed.');
        }

        return back()->with('success', 'Your password has been changed.');
    }

    public function resendGuardianSms(Request $request, GuardianConsentRequests $requests): RedirectResponse
    {
        $consent = $request->user()->guardianConsent;

        if (! $consent || $consent->status !== 'pending') {
            return back()->with('error', 'There is no consent request waiting for your guardian.');
        }

        $requests->send($consent);

        return back()->with('success', 'We sent the consent SMS to your parent or guardian again.');
    }
}
