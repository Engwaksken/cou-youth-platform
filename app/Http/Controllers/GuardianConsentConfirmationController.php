<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\GuardianConsent;
use App\Services\Safeguarding\GuardianConsentRequests;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The page a parent or guardian opens from the consent SMS. The link is signed
 * and expires; the 6-digit code from the same SMS proves they hold that phone.
 */
final class GuardianConsentConfirmationController extends Controller
{
    public function show(GuardianConsent $consent, SmsSender $sms): View
    {
        $consent->loadMissing('user.youthProfile');

        return view('public.guardian-consent', [
            'consent' => $consent,
            'youthFirstName' => strtok((string) $consent->user?->name, ' ') ?: 'Your child',
            'maskedPhone' => $sms->mask((string) $consent->guardian_phone),
            'formAction' => request()->fullUrl(),
        ]);
    }

    public function store(Request $request, GuardianConsent $consent, GuardianConsentRequests $requests): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
            'decision' => ['required', 'in:approve,decline'],
            'agree' => ['required_if:decision,approve', 'accepted_if:decision,approve'],
        ], [
            'agree.required_if' => 'Please tick the box to confirm you give consent.',
            'agree.accepted_if' => 'Please tick the box to confirm you give consent.',
        ]);

        if ($consent->status !== 'pending') {
            return back()->with('status', 'This consent request has already been answered. Thank you.');
        }

        if ($data['decision'] === 'approve') {
            $requests->confirm($consent, $data['code']);

            return back()->with('status', 'Thank you. Your consent is recorded and the account is now fully open.');
        }

        $requests->decline($consent, $data['code']);

        return back()->with('status', 'Thank you. You declined consent, so the account stays limited. The Diocesan youth office may contact you.');
    }
}
