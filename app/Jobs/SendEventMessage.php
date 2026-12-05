<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\EventRegistration;
use App\Services\Events\EventMessenger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one participant one event message, off the web request (emails and SMS can be slow). */
final class SendEventMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const REGISTERED = 'registered';
    public const ATTENDED = 'attended';
    public const THANK_YOU = 'thank_you';

    public int $tries = 3;

    public function __construct(public int $registrationId, public string $kind) {}

    public function handle(EventMessenger $messenger): void
    {
        $registration = EventRegistration::query()->with(['event', 'user'])->find($this->registrationId);
        if (! $registration || ! $registration->event) {
            return;
        }

        // Each message goes once, even if the job is retried or dispatched twice.
        match ($this->kind) {
            self::REGISTERED => $registration->confirmation_sent_at ?: $messenger->registered($registration),
            self::ATTENDED => $registration->attendance_notice_sent_at ?: $messenger->attended($registration),
            self::THANK_YOU => $registration->thank_you_sent_at ?: $messenger->thankYou($registration),
            default => null,
        };
    }
}
