<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Mail\BrandedMessage;
use App\Models\EventRegistration;
use App\Services\Sms\SmsSender;
use App\Support\QrCode;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * The messages a participant gets around an event, by email and (when there is a phone) SMS:
 * the registration confirmation with their ticket, the attendance confirmation, and the
 * thank-you with a link to the event's photos and videos.
 */
final class EventMessenger
{
    public function __construct(private SmsSender $sms) {}

    public function registered(EventRegistration $registration): bool
    {
        $event = $registration->event;
        $when = $this->when($registration);
        $code = $registration->formattedTicketCode();

        $body = "You're registered for {$event->title}.\n\n"
            ."When: {$when}\n"
            .($event->venue ? "Where: {$event->venue}\n" : '')
            ."Ticket code: {$code}\n\n"
            ."At the entrance, show the QR code below or on your ticket page. The team will scan it to check you in."
            .((float) $event->fee > 0 ? "\n\nThis event has a fee of ".($event->currency ?: 'UGX').' '.number_format((float) $event->fee).'. Please pay before the event.' : '');

        $sent = $this->deliver(
            $registration,
            new BrandedMessage(
                subjectLine: "You're registered: {$event->title}",
                heading: "See you at {$event->title}!",
                messageBody: $body,
                recipientName: $registration->name,
                actionUrl: $registration->ticketUrl(),
                actionLabel: 'View your ticket',
                inlineImage: ($png = QrCode::png($registration->checkInUrl())) ? base64_encode($png) : null,
                inlineImageCaption: $code,
            ),
            "You're registered for {$event->title}, {$when}".($event->venue ? " at {$event->venue}" : '').". Ticket: {$code}. Show it at the entrance. ".$registration->ticketUrl(),
        );

        $registration->forceFill(['confirmation_sent_at' => now()])->saveQuietly();

        return $sent;
    }

    public function attended(EventRegistration $registration): bool
    {
        $event = $registration->event;
        $time = ($registration->attended_at ?: now())->format('g:i A, j M Y');

        $sent = $this->deliver(
            $registration,
            new BrandedMessage(
                subjectLine: "You're checked in: {$event->title}",
                heading: 'Welcome, you are checked in!',
                messageBody: "Your attendance at {$event->title} was confirmed at {$time}.\n\nWe're glad you're here. Photos and videos from the event will be shared with attendees afterwards.",
                recipientName: $registration->name,
                actionUrl: $registration->ticketUrl(),
                actionLabel: 'View your ticket',
            ),
            "Checked in at {$event->title} ({$time}). Welcome! Photos will be shared with attendees after the event.",
        );

        $registration->forceFill(['attendance_notice_sent_at' => now()])->saveQuietly();

        return $sent;
    }

    public function thankYou(EventRegistration $registration): bool
    {
        $event = $registration->event;
        $mediaCount = $event->media()->count();
        $galleryUrl = $mediaCount > 0 ? $registration->galleryUrl() : null;

        $body = "Thank you for being part of {$event->title}. Your presence, worship and fellowship made it what it was, and we are grateful to God for you.";
        if ($galleryUrl) {
            $body .= "\n\nWe've shared ".$mediaCount.' '.Str::plural('photo and video', $mediaCount)." from the event. Open the gallery to view them and download your favourites, one by one or all at once. The link works for 90 days.";
        }
        $body .= "\n\nWe look forward to seeing you again soon.";

        $sent = $this->deliver(
            $registration,
            new BrandedMessage(
                subjectLine: "Thank you for coming to {$event->title}",
                heading: 'Thank you for coming!',
                messageBody: $body,
                recipientName: $registration->name,
                actionUrl: $galleryUrl,
                actionLabel: $galleryUrl ? 'View & download photos' : null,
            ),
            "Thank you for attending {$event->title}!".($galleryUrl ? " Download the photos & videos: {$galleryUrl}" : ''),
        );

        $registration->forceFill(['thank_you_sent_at' => now()])->saveQuietly();

        return $sent;
    }

    /** Email when there is an address; SMS when there is a phone. True when at least one was sent. */
    private function deliver(EventRegistration $registration, BrandedMessage $mail, string $sms): bool
    {
        $sent = false;
        $email = $registration->email ?: $registration->user?->email;
        $phone = $registration->phone ?: $registration->user?->phone;

        if ($email) {
            try {
                Mail::to($email, $registration->name)->send($mail);
                $sent = true;
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($phone) {
            try {
                $sent = $this->sms->send((string) $phone, $sms) || $sent;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }

    private function when(EventRegistration $registration): string
    {
        $start = $registration->event?->starts_at;

        return $start ? $start->format('l j F Y, g:i A') : 'date to be confirmed';
    }
}
