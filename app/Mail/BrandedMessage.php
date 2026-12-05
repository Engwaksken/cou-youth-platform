<?php

declare(strict_types=1);

namespace App\Mail;

use App\Services\Branding\BrandingService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A message in the platform's branded email layout, optionally with an inline picture (a ticket QR). */
class BrandedMessage extends Mailable
{
    use Queueable;
    use SerializesModels;

    /** @param  string|null  $inlineImage  base64 PNG shown under the text */
    public function __construct(
        public string $subjectLine,
        public string $heading,
        public string $messageBody,
        public ?string $recipientName = null,
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public ?string $inlineImage = null,
        public ?string $inlineImageCaption = null,
    ) {}

    public function envelope(): Envelope
    {
        $brand = app(BrandingService::class)->data();

        return new Envelope(subject: $this->subjectLine.' | '.($brand['short_name'] ?? 'COU Youth Platform'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.branded-message', with: [
            'brand' => app(BrandingService::class)->data(),
            'subjectLine' => $this->subjectLine,
            'heading' => $this->heading,
            'messageBody' => $this->messageBody,
            'recipientName' => $this->recipientName,
            'actionUrl' => $this->actionUrl,
            'actionLabel' => $this->actionLabel,
            'inlineImagePng' => $this->inlineImage ? base64_decode($this->inlineImage) : null,
            'inlineImageCaption' => $this->inlineImageCaption,
        ]);
    }
}
