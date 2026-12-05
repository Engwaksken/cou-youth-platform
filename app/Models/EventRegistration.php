<?php

namespace App\Models;

use App\Jobs\SendEventMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class EventRegistration extends Model
{
    /** Letters and digits that cannot be confused when read aloud or typed (no 0/O, 1/I/L). */
    public const TICKET_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    protected $fillable = [
        'event_id',
        'user_id',
        'name',
        'phone',
        'email',
        'status',
        'payment_status',
        'attendance_status',
        'attended_at',
        'ticket_code',
        'checked_in_by',
        'confirmation_sent_at',
        'attendance_notice_sent_at',
        'thank_you_sent_at',
    ];

    protected $casts = [
        'attended_at' => 'datetime',
        'confirmation_sent_at' => 'datetime',
        'attendance_notice_sent_at' => 'datetime',
        'thank_you_sent_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $registration): void {
            $registration->ticket_code ??= self::newTicketCode();
            // Portal and app registrations carry only the member; keep their name on the ticket.
            if (blank($registration->name) && $registration->user_id) {
                $registration->name = User::query()->whereKey($registration->user_id)->value('name');
            }
        });

        // Every way of registering (website, youth portal, app) sends the confirmation with the ticket.
        static::created(function (self $registration): void {
            SendEventMessage::dispatch($registration->id, SendEventMessage::REGISTERED)->afterCommit();
        });

        // Every way of marking attendance (door scan, manual) confirms it to the participant once.
        static::updated(function (self $registration): void {
            if ($registration->wasChanged('attendance_status') && $registration->attendance_status === 'attended' && ! $registration->attendance_notice_sent_at) {
                SendEventMessage::dispatch($registration->id, SendEventMessage::ATTENDED)->afterCommit();
            }
        });
    }

    public static function newTicketCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::TICKET_ALPHABET[random_int(0, strlen(self::TICKET_ALPHABET) - 1)];
            }
        } while (self::query()->where('ticket_code', $code)->exists());

        return $code;
    }

    /** Normalise a code typed at the door: any case, with or without spaces and dashes. */
    public static function normaliseTicketCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function certificate()
    {
        return $this->hasOne(EventCertificate::class);
    }

    public function hasAttended(): bool
    {
        return $this->attendance_status === 'attended';
    }

    /** The ticket code printed as two groups, e.g. "K7QH-9XM2". */
    public function formattedTicketCode(): string
    {
        return trim(chunk_split((string) $this->ticket_code, 4, '-'), '-');
    }

    /** Ticket page anyone holding the link can open (sent by email/SMS, works without an account). */
    public function ticketUrl(): string
    {
        return URL::signedRoute('events.ticket', ['registration' => $this->id]);
    }

    /** What the ticket QR holds: the staff check-in page for this ticket. */
    public function checkInUrl(): string
    {
        return route('admin.events.check-in.ticket', ['code' => $this->ticket_code]);
    }

    /** The event's photo gallery for this participant, valid for 90 days (sent in the thank-you). */
    public function galleryUrl(): string
    {
        return URL::temporarySignedRoute('events.gallery', now()->addDays(90), ['event' => $this->event_id, 'registration' => $this->id]);
    }
}
