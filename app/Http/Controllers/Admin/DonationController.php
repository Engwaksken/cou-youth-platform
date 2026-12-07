<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\DonationCampaign;
use App\Models\OrganisationUnit;
use App\Support\ChurchOfUgandaDioceses;
use Illuminate\Database\Eloquent\Builder;
use App\Services\Notifications\PlatformUpdateNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DonationController extends Controller
{
    public function __construct(private PlatformUpdateNotificationService $updates) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $status = trim((string) $request->string('status'));
        $campaignId = $request->integer('campaign_id');
        $dioceseId = $request->integer('diocese_id');
        $purpose = in_array($request->string('purpose')->toString(), ['gifts', 'contributions'], true)
            ? $request->string('purpose')->toString()
            : '';
        $successful = ['successful', 'completed', 'paid'];

        // Every total on the page honours the diocese filter.
        $base = fn (): Builder => Donation::query()
            ->when($dioceseId > 0, fn ($query) => $query->where('diocese_id', $dioceseId));

        $donations = $base()
            ->with(['campaign', 'gateway', 'diocese', ...(\App\Services\Courses\CourseTuition::tracked() ? ['course:id,title'] : [])])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('reference', 'like', "%{$search}%")
                        ->orWhere('receipt_number', 'like', "%{$search}%")
                        ->orWhere('donor_name', 'like', "%{$search}%")
                        ->orWhere('donor_email', 'like', "%{$search}%")
                        ->orWhere('donor_phone', 'like', "%{$search}%")
                        ->orWhere('external_transaction_id', 'like', "%{$search}%");
                });
            })
            ->when($status === 'awaiting', fn ($query) => $query->where('status', 'pending')
                ->whereHas('gateway', fn ($gateway) => $gateway->where('provider', \App\Services\Payments\ManualPayments::PROVIDER)))
            ->when($status !== '' && $status !== 'awaiting', fn ($query) => $query->where('status', $status))
            ->when($campaignId > 0, fn ($query) => $query->where('campaign_id', $campaignId))
            ->when($purpose === 'gifts', fn ($query) => $query->gifts())
            ->when($purpose === 'contributions', fn ($query) => $query->contributions())
            ->when($purpose === 'tuition', fn ($query) => $query->tuition())
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $campaigns = DonationCampaign::query()
            ->withSum([
                'donations as amount_raised' => fn ($query) => $query
                    ->whereIn('status', $successful)
                    ->when($dioceseId > 0, fn ($q) => $q->where('diocese_id', $dioceseId)),
            ], 'amount')
            ->latest()
            ->get();

        // Totals count gifts; membership contributions paid online are on the
        // Membership Fees page, so they are not counted twice.
        $summary = [
            'total' => $base()->gifts()->count(),
            'successful' => $base()->gifts()->whereIn('status', $successful)->count(),
            'pending' => $base()->gifts()->where('status', 'pending')->count(),
            'failed' => $base()->gifts()->where('status', 'failed')->count(),
            'amount_raised' => (float) $base()->gifts()->whereIn('status', $successful)->sum('amount'),
            'contributions' => (float) $base()->contributions()->whereIn('status', $successful)->sum('amount'),
            'tuition' => (float) $base()->tuition()->whereIn('status', $successful)->sum('amount'),
        ];

        $feeNames = ! Donation::tracksContributions() ? collect() : DB::table('membership_fees')
            ->whereIn('id', collect($donations->items())->pluck('membership_fee_id')->filter()->unique())
            ->get(['id', 'name', 'year'])
            ->mapWithKeys(fn ($fee) => [$fee->id => $fee->name.', '.$fee->year]);

        $dioceses = ChurchOfUgandaDioceses::options();
        $dioceseNames = OrganisationUnit::query()->where('type', 'diocese')->pluck('name', 'id');
        $byDiocese = Donation::query()
            ->gifts()
            ->whereIn('status', $successful)
            ->selectRaw('diocese_id, COUNT(*) as donation_count, SUM(amount) as amount_raised')
            ->groupBy('diocese_id')
            ->orderByDesc('amount_raised')
            ->get()
            ->map(fn ($row) => (object) [
                'diocese_id' => $row->diocese_id,
                'name' => $row->diocese_id ? ($dioceseNames[$row->diocese_id] ?? 'Removed diocese') : 'No diocese recorded',
                'donation_count' => (int) $row->donation_count,
                'amount_raised' => (float) $row->amount_raised,
            ]);

        // Merchant code / bank transfer payments members have sent, waiting to be checked.
        $awaitingCount = Donation::query()->where('status', 'pending')
            ->whereHas('gateway', fn ($gateway) => $gateway->where('provider', \App\Services\Payments\ManualPayments::PROVIDER))
            ->count();

        return view('admin.donations.index', compact(
            'awaitingCount',
            'donations',
            'campaigns',
            'summary',
            'search',
            'status',
            'campaignId',
            'dioceseId',
            'dioceses',
            'byDiocese',
            'purpose',
            'feeNames',
        ));
    }

    public function storeCampaign(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string'],
            'target_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['required', Rule::in(['draft', 'published', 'active', 'closed'])],
            'allow_anonymous' => ['sometimes', 'boolean'],
        ]);

        $campaign = DonationCampaign::create([
            ...$validated,
            'slug' => $this->uniqueSlug($validated['title']),
            'currency' => strtoupper($validated['currency']),
            'allow_anonymous' => $request->boolean('allow_anonymous'),
            'created_by' => $request->user()?->id,
        ]);

        if (in_array($campaign->status, ['published', 'active'], true)) {
            $this->updates->notifyYouth(
                'New donation campaign: '.$campaign->title,
                $campaign->description ?: 'A new youth ministry donation campaign is available.',
                route('public.donate'),
                null,
                'all',
                $request->user()?->id,
                'donations',
            );
        }

        return back()->with('success', 'Donation campaign created successfully.');
    }

    public function updateCampaign(Request $request, DonationCampaign $campaign): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string'],
            'target_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['required', Rule::in(['draft', 'published', 'active', 'closed'])],
            'allow_anonymous' => ['sometimes', 'boolean'],
        ]);

        $campaign->update([
            ...$validated,
            'slug' => $campaign->title === $validated['title']
                ? $campaign->slug
                : $this->uniqueSlug($validated['title'], $campaign->id),
            'currency' => strtoupper($validated['currency']),
            'allow_anonymous' => $request->boolean('allow_anonymous'),
        ]);

        if (in_array($campaign->status, ['published', 'active'], true)) {
            $this->updates->notifyYouth(
                'Donation campaign updated: '.$campaign->title,
                $campaign->description ?: 'Donation campaign information has been updated.',
                route('public.donate'),
                null,
                'all',
                $request->user()?->id,
                'donations',
            );
        }

        return back()->with('success', 'Donation campaign updated successfully.');
    }

    public function destroyCampaign(Request $request, DonationCampaign $campaign): RedirectResponse
    {
        if ($campaign->donations()->exists()) {
            return back()->withErrors([
                'campaign' => 'This campaign already has donations and cannot be deleted. Close it instead.',
            ]);
        }

        $title = $campaign->title;
        $wasVisible = in_array($campaign->status, ['published', 'active'], true);
        $campaign->delete();

        if ($wasVisible) {
            $this->updates->notifyYouth(
                'Donation campaign removed: '.$title,
                'This donation campaign is no longer available.',
                route('public.donate'),
                null,
                'all',
                $request->user()?->id,
                'donations',
            );
        }

        return back()->with('success', 'Donation campaign deleted successfully.');
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'campaign';
        $slug = $base;
        $counter = 2;

        while (DonationCampaign::query()
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    /** A merchant code / bank transfer payment found on the statement: mark it paid (the receipt is emailed). */
    public function confirmPayment(Request $request, Donation $donation, \App\Services\Payments\DonationStatusUpdater $statuses): RedirectResponse
    {
        $this->assertAwaitingConfirmation($donation);
        $data = $request->validate([
            'external_transaction_id' => ['nullable', 'string', 'max:100'],
        ]);

        $response = is_array($donation->gateway_response) ? $donation->gateway_response : [];
        $statuses->apply(
            $donation,
            'SUCCESSFUL',
            filled($data['external_transaction_id'] ?? null) ? trim((string) $data['external_transaction_id']) : $donation->external_transaction_id,
            $response + ['confirmed_by' => $request->user()->id, 'confirmed_at' => now()->toIso8601String()],
        );

        return redirect()->to(route('admin.donations.index').'#donations-transactions')
            ->with('success', 'Payment confirmed. The receipt has been emailed to the giver.');
    }

    /** Not found on the statement: mark it failed, with the reason the member will see. */
    public function rejectPayment(Request $request, Donation $donation, \App\Services\Payments\DonationStatusUpdater $statuses): RedirectResponse
    {
        $this->assertAwaitingConfirmation($donation);
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $response = is_array($donation->gateway_response) ? $donation->gateway_response : [];
        $statuses->apply($donation, 'FAILED', null, [
            ...$response,
            'statusMessage' => filled($data['reason'] ?? null) ? trim((string) $data['reason']) : 'We could not find this payment on the statement',
            'rejected_by' => $request->user()->id,
            'rejected_at' => now()->toIso8601String(),
        ]);

        return redirect()->to(route('admin.donations.index').'#donations-transactions')
            ->with('success', 'Payment marked as not received.');
    }

    private function assertAwaitingConfirmation(Donation $donation): void
    {
        abort_unless(
            $donation->status === 'pending' && \App\Services\Payments\ManualPayments::isManualDonation($donation),
            422,
            'Only merchant code and bank transfer payments that are awaiting confirmation can be confirmed here.'
        );
    }
}
