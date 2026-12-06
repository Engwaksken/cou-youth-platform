<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Donation;
use App\Services\Payments\DonationReceipts;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The branded giving / contribution receipt, with the receipt attached as a PDF. */
class DonationReceipt extends Mailable
{
    public function __construct(public Donation $donation) {}

    public function envelope(): Envelope
    {
        $details = app(DonationReceipts::class)->details($this->donation);

        return new Envelope(subject: $details['title'].' '.($this->donation->receipt_number ?: '').' | '.($details['brand']['short_name'] ?? 'COU Youth Platform'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.donation-receipt', with: app(DonationReceipts::class)->details($this->donation) + [
            'receiptUrl' => $this->donation->user_id ? route('youth.donations.receipt', $this->donation) : null,
        ]);
    }

    public function attachments(): array
    {
        $pdf = app(DonationReceipts::class)->pdf($this->donation);

        return $pdf === null ? [] : [
            Attachment::fromData(fn () => $pdf, DonationReceipts::fileName($this->donation))->withMime('application/pdf'),
        ];
    }
}
