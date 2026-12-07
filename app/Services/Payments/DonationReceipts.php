<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Mail\DonationReceipt;
use App\Models\Donation;
use App\Services\Branding\BrandingService;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Giving receipts: the details shown on the receipt page, its PDF, and the branded
 * email sent once when a payment is confirmed (however the confirmation arrived).
 */
final class DonationReceipts
{
    public const PAID = ['successful', 'paid', 'completed', 'test_successful'];

    private static ?bool $tracksEmails = null;

    public static function isPaid(Donation $donation): bool
    {
        return in_array((string) $donation->status, self::PAID, true);
    }

    public static function tracksEmails(): bool
    {
        if (self::$tracksEmails === null) {
            try {
                self::$tracksEmails = Schema::hasColumn('donations', 'receipt_emailed_at');
            } catch (Throwable) {
                return false;
            }
        }

        return self::$tracksEmails;
    }

    public static function recipient(Donation $donation): ?string
    {
        $email = trim((string) ($donation->donor_email ?: $donation->user?->email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** Email the receipt, once per payment. Returns true when it was sent now. */
    public function sendOnce(Donation $donation): bool
    {
        if (! self::isPaid($donation) || ! self::tracksEmails() || ! ($email = self::recipient($donation))) {
            return false;
        }

        // Claim the email first, so a callback and a status check arriving together send one email.
        $claimed = DB::table('donations')->where('id', $donation->id)->whereNull('receipt_emailed_at')
            ->update(['receipt_emailed_at' => now()]);
        if ($claimed !== 1) {
            return false;
        }

        try {
            Mail::to($email, $donation->is_anonymous ? null : $donation->donor_name)->send(new DonationReceipt($donation));

            return true;
        } catch (Throwable $exception) {
            report($exception);
            // Let a later status check try again.
            DB::table('donations')->where('id', $donation->id)->update(['receipt_emailed_at' => null]);

            return false;
        }
    }

    /** Everything a receipt shows. */
    public function details(Donation $donation): array
    {
        $donation->loadMissing(['campaign:id,title', 'gateway:id,name,provider', 'user:id,name,email']);
        $isTest = (string) $donation->status === 'test_successful';
        $isContribution = $donation->isContribution();

        $purpose = $donation->campaign?->title ?? 'General youth ministry support';
        if ($isContribution) {
            $fee = rescue(fn () => DB::table('membership_fees')->where('id', $donation->membership_fee_id)->first(['name', 'year']), null, false);
            $purpose = $fee ? trim($fee->name.($fee->year ? ' ('.$fee->year.')' : '')) : 'Membership contribution';
        }
        $isTuition = ! $isContribution && $donation->isTuition();
        if ($isTuition) {
            $donation->loadMissing('course:id,title');
            $purpose = $donation->course?->title ?? 'Course tuition';
        }

        $paidAt = $donation->paid_at ?? $donation->updated_at;
        $rows = array_filter([
            'Receipt number' => $donation->receipt_number ?: $donation->reference,
            'Date paid' => $paidAt?->timezone(config('app.timezone'))->format('d M Y, H:i'),
            'Received from' => $donation->is_anonymous ? 'Anonymous gift' : ($donation->donor_name ?: $donation->user?->name),
            $isContribution ? 'Contribution' : ($isTuition ? 'Tuition for' : 'Gift towards') => $purpose,
            'Payment method' => $donation->gateway?->name,
            'Paid from' => $donation->donor_phone ? self::maskPhone((string) $donation->donor_phone) : null,
            'Transaction ID' => $donation->external_transaction_id,
            'Reference' => $donation->reference,
        ], fn ($value) => filled($value));

        return [
            'donation' => $donation,
            'brand' => app(BrandingService::class)->data(),
            'title' => $isTest ? 'Test receipt' : ($isContribution ? 'Contribution receipt' : ($isTuition ? 'Tuition receipt' : 'Giving receipt')),
            'amount' => strtoupper((string) $donation->currency).' '.number_format((float) $donation->amount, 0),
            'rows' => $rows,
            'isTest' => $isTest,
            'isContribution' => $isContribution,
            'thanks' => match (true) {
                $isContribution => 'Thank you for your contribution. It has been recorded against your membership.',
                $isTuition => 'Thank you. Your course tuition is paid. Your certificate is issued when you complete the course, or straight away if you already have.',
                default => 'Thank you for your generous gift. It supports youth ministry across the Church of Uganda.',
            },
        ];
    }

    /** The receipt as a PDF, or null when PDFs cannot be made here. */
    public function pdf(Donation $donation): ?string
    {
        if (! class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return null;
        }

        try {
            // DomPDF does not fetch URLs, so the logo is embedded as a data URI.
            $logo = rescue(fn () => app(CertificateTemplates::class)->logoDataUri(), null, false);

            return \Barryvdh\DomPDF\Facade\Pdf::loadView('receipts.donation', ['forPdf' => true, 'receiptLogo' => $logo] + $this->details($donation))
                ->setPaper('a4', 'portrait')
                ->setOption('isFontSubsettingEnabled', true)
                ->output();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public static function fileName(Donation $donation): string
    {
        return 'receipt-'.preg_replace('/[^A-Za-z0-9-]+/', '-', (string) ($donation->receipt_number ?: $donation->reference)).'.pdf';
    }

    private static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return strlen($digits) > 6 ? substr($digits, 0, 5).str_repeat('•', strlen($digits) - 8).substr($digits, -3) : $phone;
    }
}
