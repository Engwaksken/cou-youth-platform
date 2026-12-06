<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Payment providers report payments at /api/v1/payments/webhooks/{gateway}.
 *
 * {gateway} is the gateway's slug (shown in Admin > Payment Gateways), or its provider
 * name (e.g. "iotec"), since that is what people tend to type into a provider's portal.
 */
final class PaymentWebhookController extends Controller
{
    public function handle(
        Request $request,
        string $gatewaySlug,
        PaymentWebhookService $service
    ): JsonResponse {
        $payload = $request->all();
        $gateway = $this->gateway($gatewaySlug, $payload);
        if (! $gateway) {
            return $this->notFound($gatewaySlug);
        }

        $result = $service->process(
            $gateway,
            $payload,
            $request->header('X-COU-Signature'),
            $request->getContent()
        );

        return response()->json([
            'success' => $result['ok'],
        ], $result['status']);
    }

    /**
     * A provider's "test callback" button, or someone opening the address in a browser:
     * answer that the address is right, without touching any payment.
     */
    public function ping(string $gatewaySlug): JsonResponse
    {
        $gateway = $this->gateway($gatewaySlug, []);
        if (! $gateway) {
            return $this->notFound($gatewaySlug);
        }

        return response()->json([
            'success' => true,
            'message' => 'Callback address for '.$gateway->name.' is working. Payment updates are sent here with POST.',
        ]);
    }

    private function gateway(string $slug, array $payload): ?PaymentGateway
    {
        $slug = strtolower(trim($slug));

        $bySlug = PaymentGateway::query()->where('slug', $slug)->where('is_enabled', true)->first();
        if ($bySlug) {
            return $bySlug;
        }

        // The provider name ("iotec", "mtn_momo", also "mtn-momo").
        $candidates = PaymentGateway::query()
            ->whereIn('provider', array_unique([$slug, str_replace('-', '_', $slug)]))
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        if ($candidates->count() <= 1) {
            return $candidates->first();
        }

        // Several gateways of that provider: use the one the payment belongs to.
        $reference = trim((string) (Arr::get($payload, 'externalId') ?? Arr::get($payload, 'reference') ?? Arr::get($payload, 'external_id') ?? ''));
        $gatewayId = $reference === '' ? null : Donation::query()
            ->where('reference', $reference)
            ->whereIn('payment_gateway_id', $candidates->pluck('id'))
            ->value('payment_gateway_id');

        return $candidates->firstWhere('id', $gatewayId) ?? $candidates->first();
    }

    private function notFound(string $slug): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'No enabled payment gateway "'.$slug.'". Copy the callback address from Admin > Payment Gateways.',
        ], 404);
    }
}
