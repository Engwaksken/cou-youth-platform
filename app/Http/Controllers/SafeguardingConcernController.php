<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SafeguardingConcern;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Audit\AuditService;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Report a concern" (concept section 11): a private route from any member to
 * the Diocesan and Provincial safeguarding officers, kept apart from public
 * content reports. Urgent reports text the officers straight away (no details
 * in the SMS).
 */
final class SafeguardingConcernController extends Controller
{
    /**
     * The member's own reports with their progress, and the report form in a modal.
     * Only the reference, topic, date and status are shown back: never the details or the
     * officers' notes, in case someone else gets into the account.
     */
    public function create(Request $request): View
    {
        $concerns = SafeguardingConcern::query()
            ->where('reporter_user_id', $request->user()->id)
            ->latest()
            ->get(['id', 'reference', 'category', 'urgent', 'status', 'created_at', 'updated_at', 'closed_at']);

        return view('youth.report-concern', [
            'categories' => SafeguardingConcern::CATEGORIES,
            'concerns' => $concerns,
        ]);
    }

    public function store(Request $request, AuditService $audit, SmsSender $sms): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(SafeguardingConcern::CATEGORIES))],
            'about' => ['required', 'string', 'max:300'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'urgent' => ['nullable', 'boolean'],
            'contact_ok' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $profile = $user->youthProfile;

        $concern = SafeguardingConcern::create([
            'reporter_user_id' => $user->id,
            'organisation_unit_id' => $profile?->organisation_unit_id ?? $profile?->diocese_id ?? $user->diocese_id,
            'category' => $data['category'],
            'urgent' => (bool) ($data['urgent'] ?? false),
            'about' => $data['about'],
            'description' => $data['description'],
            'contact_ok' => (bool) ($data['contact_ok'] ?? false),
            'status' => 'new',
        ]);

        // The audit log records that a concern exists, never its contents.
        $audit->log('safeguarding_concern.reported', 'safeguarding', $concern, null, ['reference' => $concern->reference, 'urgent' => $concern->urgent], $user->id);

        if ($concern->urgent) {
            foreach ($this->officersFor($concern) as $officer) {
                $sms->send((string) $officer->phone, "COU Youth: urgent safeguarding concern {$concern->reference} was reported. Sign in to the admin dashboard to review it today.");
            }
        }

        return redirect()->route('safeguarding.concerns.create')->with('concern_reference', $concern->reference);
    }

    /** Safeguarding officers covering the concern's unit (or the whole Province), with a verified phone. */
    private function officersFor(SafeguardingConcern $concern)
    {
        $officerIds = UserOrganisationRole::query()
            ->where('is_active', true)
            ->where('role', 'safeguarding_officer')
            ->where(fn ($query) => $query->whereNull('organisation_unit_id')
                ->when($concern->organisation_unit_id, fn ($q) => $q->orWhere('organisation_unit_id', $concern->organisation_unit_id)))
            ->pluck('user_id');

        return User::query()->whereIn('id', $officerIds)->whereNotNull('phone_verified_at')->get();
    }
}
