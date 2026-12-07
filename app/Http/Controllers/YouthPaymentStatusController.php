<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Services\Payments\DonationReceipts;
use App\Services\Payments\DonationStatusUpdater;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentStatusSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The member's side of a payment after it starts: the "waiting for your PIN" popup asks
 * here until the payment succeeds or fails, then shows the receipt.
 */
final class YouthPaymentStatusController extends Controller
{
    /** How often the provider is asked while the popup waits (callbacks usually arrive first). */
    private const PROVIDER_CHECK_SECONDS = 4;

    public function status(Request $request, Donation $donation, PaymentGatewayManager $payments, DonationStatusUpdater $statuses): JsonResponse
    {
        $this->authorizeOwner($request, $donation);

        if ($donation->status === 'pending' && $donation->gateway && Cache::add('donation-status-check:'.$donation->id, 1, self::PROVIDER_CHECK_SECONDS)) {
            try {
                $result = $payments->queryDonationStatus($donation, $donation->gateway);
                $donation = $statuses->apply(
                    $donation,
                    (string) ($result['status'] ?? 'pending'),
                    $result['transaction_id'] ?? null,
                    is_array($result['provider_response'] ?? null) ? $result['provider_response'] : null,
                );
            } catch (Throwable $exception) {
                // Providers without status checks, or a slow provider: keep waiting for the callback.
                if (! str_contains($exception->getMessage(), 'does not support transaction status')) {
                    report($exception);
                }
            }
        }

        $donation->refresh();
        // Normally sent when the payment is confirmed; this catches one that failed to send.
        if (DonationReceipts::isPaid($donation) && DonationReceipts::tracksEmails() && ! $donation->receipt_emailed_at) {
            app(DonationReceipts::class)->sendOnce($donation);
            $donation->refresh();
        }

        return response()->json(PaymentStatusSummary::for($donation));
    }

    public function receipt(Request $request, Donation $donation, DonationReceipts $receipts): Response
    {
        $this->authorizeOwner($request, $donation);
        abort_unless(DonationReceipts::isPaid($donation), 404);

        if ($request->boolean('download')) {
            $pdf = $receipts->pdf($donation);
            abort_if($pdf === null, 501, 'PDF receipts are not available right now. Use Print instead.');

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.DonationReceipts::fileName($donation).'"',
            ]);
        }

        return response()->view('receipts.donation', $receipts->details($donation));
    }

    /** Card and bank checkouts send the member back here when they finish on the provider's page. */
    public function returned(Request $request, string $reference): RedirectResponse
    {
        $donation = Donation::query()->where('reference', $reference)->where('user_id', $request->user()->id)->first();

        return redirect()->route('youth.donations', ($donation?->isContribution() || $donation?->isTuition()) ? ['history' => 'contributions'] : [])
            ->with($donation ? ['payment_watch' => $donation->id] : []);
    }

    private function authorizeOwner(Request $request, Donation $donation): void
    {
        abort_unless((int) $donation->user_id === (int) $request->user()->id, 404);
    }
}
