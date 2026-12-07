<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\DonationCampaign;
use App\Models\PaymentGateway;
use App\Services\Finance\MembershipContributions;
use App\Services\Payments\DonationStatusUpdater;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class DonationController extends Controller
{
    public function campaigns(): JsonResponse
    {
        $campaigns = DonationCampaign::query()
            ->whereIn('status', ['published', 'active', 'open'])
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->withSum([
                'donations as amount_raised' => fn ($query) => $query->whereIn('status', ['successful', 'paid', 'completed']),
            ], 'amount')
            ->latest()
            ->paginate(12);

        return response()->json(['success' => true, 'data' => $campaigns]);
    }

    public function gateways(Request $request): JsonResponse
    {
        // A public route: the app sends its token when signed in, so admins also see test gateways.
        $gateways = PaymentGatewayManager::availableFor($request->user() ?? auth('sanctum')->user())
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'provider', 'currency', 'is_test_mode', 'settings'])
            ->map(fn (\App\Models\PaymentGateway $gateway) => [
                ...$gateway->only(['id', 'name', 'slug', 'provider', 'currency', 'is_test_mode']),
                // Merchant code / bank details members pay to; then they send the transaction ID.
                'payment_details' => \App\Services\Payments\ManualPayments::isManual($gateway->provider)
                    ? \App\Services\Payments\ManualPayments::details($gateway)
                    : null,
                'needs_reference' => \App\Services\Payments\ManualPayments::isManual($gateway->provider),
            ])
            ->values();

        return response()->json(['success' => true, 'data' => $gateways]);
    }

    /** Membership contributions the signed-in member can pay online. */
    public function contributions(Request $request, MembershipContributions $contributions): JsonResponse
    {
        $fees = $contributions->feesFor($request->user());

        return response()->json([
            'success' => true,
            'data' => $fees->map(fn (object $fee) => $contributions->toApi($fee))->values(),
        ]);
    }

    public function show(Request $request, Donation $donation): JsonResponse
    {
        $this->authoriseOwner($request, $donation);
        $donation->load(['campaign:id,title,slug', 'gateway:id,name,slug,provider,currency']);

        return response()->json([
            'success' => true,
            'data' => $this->donationPayload($donation),
        ]);
    }

    public function verify(
        Request $request,
        Donation $donation,
        PaymentGatewayManager $payments,
        DonationStatusUpdater $statusUpdater
    ): JsonResponse {
        $this->authoriseOwner($request, $donation);

        $gateway = $donation->gateway;
        if (! $gateway) {
            return response()->json([
                'success' => false,
                'message' => 'The payment gateway for this donation is unavailable.',
            ], 422);
        }

        if (in_array($donation->status, ['successful', 'paid', 'completed', 'test_successful'], true)) {
            $donation->load(['campaign:id,title,slug', 'gateway:id,name,slug,provider,currency']);

            return response()->json([
                'success' => true,
                'message' => 'Payment has already been confirmed.',
                'data' => $this->donationPayload($donation),
            ]);
        }

        try {
            $providerStatus = $payments->queryDonationStatus($donation, $gateway);
            $newStatus = (string) ($providerStatus['status'] ?? 'pending');

            $donation = $statusUpdater->apply(
                $donation,
                $newStatus,
                $providerStatus['transaction_id'] ?? null,
                is_array($providerStatus['provider_response'] ?? null)
                    ? $providerStatus['provider_response']
                    : null,
            );

            $donation->load(['campaign:id,title,slug', 'gateway:id,name,slug,provider,currency']);

            return response()->json([
                'success' => true,
                'message' => $donation->status === 'successful'
                    ? 'Payment confirmed successfully.'
                    : 'Payment status refreshed.',
                'data' => $this->donationPayload($donation),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'We could not verify the payment status right now. Please try again shortly.',
            ], 422);
        }
    }

    public function store(Request $request, PaymentGatewayManager $payments, MembershipContributions $contributions): JsonResponse
    {
        $validated = $request->validate([
            'campaign_id' => ['nullable', 'integer', 'exists:donation_campaigns,id'],
            'membership_fee_id' => ['nullable', 'integer'],
            // Tuition for a paid course.
            'course_id' => ['nullable', 'integer'],
            'payment_gateway_id' => ['required', 'integer', 'exists:payment_gateways,id'],
            'amount' => ['required', 'numeric', 'min:100'],
            'currency' => ['required', 'string', 'size:3'],
            'is_anonymous' => ['sometimes', 'boolean'],
            'donor_name' => ['nullable', 'string', 'max:150'],
            'donor_email' => ['nullable', 'email', 'max:190'],
            'donor_phone' => ['nullable', 'string', 'max:40'],
            // Merchant code / bank transfer: the transaction ID from the SMS or bank slip.
            'payer_reference' => ['nullable', 'string', 'max:100'],
        ]);

        $validated['currency'] = strtoupper($validated['currency']);
        $validated['is_anonymous'] = (bool) ($validated['is_anonymous'] ?? false);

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
            $validated['membership_fee_id'] = $fee->id;
        } else {
            unset($validated['membership_fee_id']);
        }

        if (! empty($validated['course_id']) && empty($validated['membership_fee_id'])) {
            // Course tuition, not a gift: no campaign, and the learner is named.
            $course = app(\App\Services\Courses\CourseTuition::class)->checkPayment($request->user(), (int) $validated['course_id'], (float) $validated['amount'], $validated['currency']);
            $validated['campaign_id'] = null;
            $validated['is_anonymous'] = false;
            $validated['course_id'] = $course->id;
        } else {
            unset($validated['course_id']);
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

        if (\App\Services\Payments\PaymentGatewayManager::needsPhone($gateway->provider) && blank($validated['donor_phone'] ?? null)) {
            throw ValidationException::withMessages([
                'donor_phone' => 'A mobile money phone number is required for this payment method.',
            ]);
        }
        $validated['donor_phone'] = \App\Services\Payments\PaymentGatewayManager::standardPhone($gateway, $validated['donor_phone'] ?? null);

        if ($validated['is_anonymous']) {
            $validated['donor_name'] = null;
        }

        // Merchant code / bank transfer: the member has paid and sends the transaction ID.
        $payerReference = \App\Services\Payments\ManualPayments::isManual($gateway->provider)
            ? \App\Services\Payments\ManualPayments::reference($validated['payer_reference'] ?? null, $gateway)
            : null;
        unset($validated['payer_reference']);
        if ($payerReference !== null) {
            $validated['external_transaction_id'] = $payerReference;
        }

        $donation = Donation::create([
            ...$validated,
            'reference' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'diocese_id' => $request->user()->youthProfile?->diocese_id,
            'status' => 'pending',
        ]);

        try {
            $payment = $payments->initializeDonation($donation, $gateway);

            if (isset($payment['provider_response'])) {
                $donation->forceFill(['gateway_response' => $payment['provider_response']])->save();
            }
            if ($payerReference !== null) {
                $sent = $donation->fresh();
                dispatch(fn () => app(\App\Services\Payments\ManualPaymentAlerts::class)->submitted($sent))->afterResponse();
            }

            return response()->json([
                'success' => true,
                'message' => $fee ? 'Contribution payment started successfully.' : 'Donation payment started successfully.',
                'data' => [
                    'donation' => $donation->fresh(),
                    'payment' => $payment,
                ],
            ], 201);
        } catch (Throwable $exception) {
            report($exception);
            // Keep the reason so admins can see it on the donation.
            $donation->forceFill([
                'status' => 'failed',
                'gateway_response' => ['error' => mb_substr($exception->getMessage(), 0, 500), 'stage' => 'start'],
            ])->save();

            $error = \App\Services\Payments\PaymentStartError::forMember($exception);

            return response()->json([
                'success' => false,
                'message' => $error['message'],
                'errors' => [$error['field'] => [$error['message']]],
            ], 422);
        }
    }

    private function authoriseOwner(Request $request, Donation $donation): void
    {
        abort_unless((int) $donation->user_id === (int) $request->user()->id, 404);
    }

    private function donationPayload(Donation $donation): array
    {
        return [
            'id' => $donation->id,
            'reference' => $donation->reference,
            'amount' => $donation->amount,
            'currency' => $donation->currency,
            'status' => $donation->status,
            'external_transaction_id' => $donation->external_transaction_id,
            'receipt_number' => $donation->receipt_number,
            'paid_at' => $donation->paid_at,
            'campaign' => $donation->campaign,
            'membership_fee_id' => $donation->membership_fee_id,
            'course_id' => $donation->course_id,
            'gateway' => $donation->gateway,
            // Title, message and receipt details for the app's payment popup.
            'summary' => \App\Services\Payments\PaymentStatusSummary::for($donation),
        ];
    }
}
