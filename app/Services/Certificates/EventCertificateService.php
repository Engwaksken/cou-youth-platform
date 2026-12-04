<?php

declare(strict_types=1);

namespace App\Services\Certificates;

use App\Models\Event;
use App\Models\EventCertificate;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Support\Str;

final class EventCertificateService
{
    /**
     * Issues a certificate to everyone marked as attended who has none yet.
     *
     * @return int how many were issued
     */
    public function issueForEvent(Event $event, User $issuer): int
    {
        $issued = 0;

        EventRegistration::query()
            ->with('user:id,name')
            ->where('event_id', $event->id)
            ->where('attendance_status', 'attended')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('event_certificates')
                ->whereColumn('event_certificates.event_registration_id', 'event_registrations.id'))
            ->orderBy('id')
            ->each(function (EventRegistration $registration) use ($event, $issuer, &$issued): void {
                $this->issue($event, $registration, $issuer);
                $issued++;
            });

        return $issued;
    }

    public function issue(Event $event, EventRegistration $registration, User $issuer): EventCertificate
    {
        return EventCertificate::query()->firstOrCreate(
            ['event_registration_id' => $registration->id],
            [
                'uuid' => (string) Str::uuid(),
                'event_id' => $event->id,
                'user_id' => $registration->user_id,
                'recipient_name' => mb_substr((string) ($registration->user?->name ?: $registration->name ?: 'Participant'), 0, 160),
                'certificate_number' => sprintf('COU-E-%s-%04d-%06d', now()->format('Y'), $event->id, $registration->id),
                'issued_at' => now(),
                'issued_by' => $issuer->id,
            ],
        );
    }
}
