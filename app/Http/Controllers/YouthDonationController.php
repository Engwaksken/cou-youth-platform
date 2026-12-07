<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Models\DonationCampaign;
use App\Models\PaymentGateway;
use App\Services\Finance\MembershipContributions;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use App\Services\Payments\PaymentStartError;
use RuntimeException;
use Throwable;

final class YouthDonationController extends Controller
{
    public function index(Request $request, MembershipContributions $contributions): View
    {
        $user = $request->user();
        $fees = $contributions->feesFor($user);
        $campaigns = Schema::hasTable('donation_campaigns')
            ? DonationCampaign::query()
                ->whereIn('status', ['published', 'active', 'open'])
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->orderBy('title')
                ->get()
            : collect();

        $gateways = Schema::hasTable('payment_gateways')
            ? PaymentGatewayManager::availableFor($request->user())
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug', 'provider', 'currency', 'is_test_mode', 'settings'])
            : collect();

        $donations = Schema::hasTable('donations')
            ? Donation::query()
                ->gifts()
                ->with(['campaign:id,title', 'gateway:id,name,provider,currency'])
                ->where('user_id', $user->id)
                ->latest()
                ->paginate(10, ['*'], 'donations_page')
                ->withQueryString()
            : collect();

        $membershipPayments = Schema::hasTable('membership_fee_payments')
            ? DB::table('membership_fee_payments as p')
                ->leftJoin('membership_fees as f', 'f.id', '=', 'p.membership_fee_id')
                ->where('p.user_id', $user->id)
                ->select('p.*', 'f.name as fee_name', 'f.year as fee_year')
                ->orderByDesc('p.paid_at')
                ->paginate(10, ['*'], 'contributions_page')
                ->withQueryString()
            : null;

        $successful = Schema::hasTable('donations')
            ? Donation::query()
                ->gifts()
                ->where('user_id', $user->id)
                ->whereIn('status', ['successful', 'paid', 'completed'])
                ->get(['amount', 'currency'])
            : collect();

        $pendingCount = Schema::hasTable('donations')
            ? Donation::query()->where('user_id', $user->id)->where('status', 'pending')->count()
            : 0;

        // Tuition for a paid course, opened from the course page with ?course=ID.
        $tuitionCourse = null;
        $tuition = null;
        $courseId = $request->integer('course') ?: (old('_form') === 'tuition' ? (int) old('course_id') : 0);
        if ($courseId && \App\Services\Courses\CourseTuition::tracked()) {
            $tuitionCourse = \App\Models\Course::query()->whereKey($courseId)->where('is_published', true)->first();
            if ($tuitionCourse && $tuitionCourse->requiresTuition()) {
                $tuition = app(\App\Services\Courses\CourseTuition::class)->status($tuitionCourse, $user);
            } else {
                $tuitionCourse = null;
            }
        }

        $tuitionPayments = \App\Services\Courses\CourseTuition::tracked()
            ? Donation::query()->tuition()->with('course:id,title')->where('user_id', $user->id)->latest()->limit(20)->get()
            : collect();

        return view('youth.donations', [
            'tuitionCourse' => $tuitionCourse,
            'tuition' => $tuition,
            'tuitionPayments' => $tuitionPayments,
            'campaigns' => $campaigns,
            'gateways' => $gateways,
            'donations' => $donations,
            'membershipPayments' => $membershipPayments,
            'fees' => $fees,
            'selectedFee' => $request->integer('fee') ?: null,
            'selectedCampaign' => $request->integer('campaign') ?: null,
            'stats' => [
                'donation_count' => Schema::hasTable('donations') ? Donation::query()->gifts()->where('user_id', $user->id)->count() : 0,
                'successful_ugx' => (float) $successful->where('currency', 'UGX')->sum(fn ($item) => (float) $item->amount),
                'pending' => $pendingCount,
                'other_contributions' => $membershipPayments?->total() ?? 0,
            ],
        ]);
    }

    public function store(Request $request, PaymentGatewayManager $payments, MembershipContributions $contributions): RedirectResponse
    {
        $validated = $request->validate([
            'campaign_id' => ['nullable', 'integer', 'exists:donation_campaigns,id'],
            'membership_fee_id' => ['nullable', 'integer'],
            // Tuition for a paid course.
            'course_id' => ['nullable', 'integer'],
            'payment_gateway_id' => ['required', 'integer', 'exists:payment_gateways,id'],
            'amount' => ['required', 'numeric', 'min:100'],
            'currency' => ['required', 'string', 'size:3'],
            'donor_phone' => ['nullable', 'string', 'max:40'],
            // Merchant code / bank transfer: the transaction ID from the SMS or bank slip.
            'payer_reference' => ['nullable', 'string', 'max:100'],
            'is_anonymous' => ['sometimes', 'boolean'],
        ]);

        $validated['currency'] = strtoupper($validated['currency']);
        $validated['is_anonymous'] = $request->boolean('is_anonymous');

        $gateway = PaymentGatewayManager::availableFor($request->user())
            ->whereKey($validated['payment_gateway_id'])
            ->first();

        if (! $gateway) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => 'The selected payment method is currently unavailable.',
            ]);
        }

        if (strtoupper((string) $gateway->currency) !== $validated['currency']) {
            throw ValidationException::withMessages([
                'currency' => sprintf('The selected payment method accepts %s payments.', strtoupper((string) $gateway->currency)),
            ]);
        }

        $fee = null;
        if (! empty($validated['membership_fee_id'])) {
            // A contribution, not a gift: no campaign, and the member is named.
            $fee = $contributions->checkPayment($request->user(), (int) $validated['membership_fee_id'], (float) $validated['amount'], $validated['currency']);
            $validated['campaign_id'] = null;
            $validated['is_anonymous'] = false;
        }

        $course = null;
        if (! $fee && ! empty($validated['course_id'])) {
            // Course tuition, not a gift: no campaign, and the learner is named.
            $course = app(\App\Services\Courses\CourseTuition::class)->checkPayment($request->user(), (int) $validated['course_id'], (float) $validated['amount'], $validated['currency']);
            $validated['campaign_id'] = null;
            $validated['is_anonymous'] = false;
        }

        if (! empty($validated['campaign_id'])) {
            $campaign = DonationCampaign::query()
                ->whereKey($validated['campaign_id'])
                ->whereIn('status', ['published', 'active', 'open'])
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->first();

            if (! $campaign) {
                throw ValidationException::withMessages([
                    'campaign_id' => 'This donation campaign is not currently accepting donations.',
                ]);
            }

            if (strtoupper((string) $campaign->currency) !== $validated['currency']) {
                throw ValidationException::withMessages([
                    'currency' => sprintf('This campaign accepts donations in %s.', strtoupper((string) $campaign->currency)),
                ]);
            }

            if ($validated['is_anonymous'] && ! $campaign->allow_anonymous) {
                throw ValidationException::withMessages([
                    'is_anonymous' => 'Anonymous donations are not enabled for this campaign.',
                ]);
            }
        }

        $user = $request->user();
        if (PaymentGatewayManager::needsPhone($gateway->provider) && blank($validated['donor_phone'])) {
            throw ValidationException::withMessages([
                'donor_phone' => 'A mobile money phone number is required for this payment method.',
            ]);
        }
        $validated['donor_phone'] = PaymentGatewayManager::standardPhone($gateway, $validated['donor_phone'] ?? null);
        $payerReference = \App\Services\Payments\ManualPayments::isManual($gateway->provider)
            ? \App\Services\Payments\ManualPayments::reference($validated['payer_reference'] ?? null, $gateway)
            : null;

        $donation = Donation::create([
            'reference' => (string) Str::uuid(),
            'campaign_id' => $validated['campaign_id'] ?? null,
            ...(Donation::tracksContributions() ? ['membership_fee_id' => $fee?->id] : []),
            ...($course ? ['course_id' => $course->id] : []),
            'user_id' => $user->id,
            'payment_gateway_id' => $gateway->id,
            'diocese_id' => $user->youthProfile?->diocese_id,
            'amount' => $validated['amount'],
            'currency' => $validated['currency'],
            'status' => 'pending',
            'is_anonymous' => $validated['is_anonymous'],
            'donor_name' => $validated['is_anonymous'] ? null : $user->name,
            'donor_email' => $user->email,
            'donor_phone' => $validated['donor_phone'] ?? null,
            'external_transaction_id' => $payerReference,
        ]);

        try {
            $payment = $payments->initializeDonation($donation, $gateway);

            $donation->forceFill([
                'gateway_response' => is_array($payment['provider_response'] ?? null)
                    ? $payment['provider_response']
                    : $donation->gateway_response,
                'external_transaction_id' => $payment['provider_reference'] ?? $donation->external_transaction_id,
            ])->save();

            if ($payerReference !== null) {
                // Tell the admins who confirm payments, once the member has their answer.
                $sent = $donation->fresh();
                dispatch(fn () => app(\App\Services\Payments\ManualPaymentAlerts::class)->submitted($sent))->afterResponse();
            }

            $checkoutUrl = trim((string) ($payment['checkout_url'] ?? ''));
            if ($checkoutUrl !== '') {
                return redirect()->away($this->safeCheckoutUrl($checkoutUrl));
            }

            // The page opens a popup that waits for the PIN approval and shows the result.
            return redirect()
                ->route('youth.donations', ($fee || $course) ? ['history' => 'contributions'] : [])
                ->with('payment_watch', $donation->id)
                ->with('success', (string) ($payment['message'] ?? match (true) {
                    $fee !== null => 'Contribution payment started successfully.',
                    $course !== null => 'Tuition payment started successfully.',
                    default => 'Donation payment started successfully.',
                }));
        } catch (Throwable $exception) {
            report($exception);
            // Keep the reason so admins can see it on the donation.
            $donation->forceFill([
                'status' => 'failed',
                'gateway_response' => ['error' => mb_substr($exception->getMessage(), 0, 500), 'stage' => 'start'],
            ])->save();

            $error = PaymentStartError::forMember($exception);

            return back()
                ->withInput()
                ->withErrors([$error['field'] => $error['message']]);
        }
    }

    private function safeCheckoutUrl(string $url): string
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('Payment provider returned an invalid checkout URL.');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $allowedSchemes = app()->environment('production') ? ['https'] : ['http', 'https'];

        if (! in_array($scheme, $allowedSchemes, true)) {
            throw new RuntimeException('Payment provider returned an insecure checkout URL.');
        }

        return $url;
    }
}
