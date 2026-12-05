<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Event extends Model
{
    protected $fillable = [
        'organisation_unit_id',
        'title',
        'category',
        'description',
        'starts_at',
        'ends_at',
        'venue',
        'theme',
        'speaker',
        'organizer',
        'target_age_categories',
        'registration_required',
        'fee',
        'currency',
        'capacity',
        'registration_deadline',
        'poster_path',
        'status',
        'created_by',
        'qr_token',
        'allow_external_registration',
        'external_registration_url',
        'directions',
        'contact_name',
        'contact_phone',
        'contact_email',
        'thank_you_sent_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'registration_deadline' => 'datetime',
        'target_age_categories' => 'array',
        'registration_required' => 'boolean',
        'allow_external_registration' => 'boolean',
        'fee' => 'decimal:2',
        'thank_you_sent_at' => 'datetime',
    ];

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $event): void {
            if (empty($event->qr_token)) {
                $event->qr_token = Str::random(32);
            }
        });
    }

    public function registrationUrl(): string
    {
        return route('public.event.register', $this->qr_token);
    }

    public function media(): HasMany
    {
        return $this->hasMany(EventMedia::class)->orderBy('id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /** Registration statuses that take up a place at the event. */
    public const ACTIVE_REGISTRATION_STATUSES = ['registered', 'confirmed', 'attended'];

    public function isMission(): bool
    {
        return strtolower(trim((string) $this->category)) === 'mission';
    }

    public function activeRegistrationCount(): int
    {
        if (array_key_exists('active_registrations_count', $this->attributes)) {
            return (int) $this->attributes['active_registrations_count'];
        }

        return $this->registrations()->whereIn('status', self::ACTIVE_REGISTRATION_STATUSES)->count();
    }

    public function spotsLeft(): ?int
    {
        return $this->capacity ? max(0, (int) $this->capacity - $this->activeRegistrationCount()) : null;
    }

    /**
     * Registration availability as shown to youth and visitors. Covers the deadline and
     * capacity checks the registration endpoints enforce, so pages don't offer a Register
     * action that will be refused. It also treats past events as ended.
     *
     * @return 'open'|'external'|'not_required'|'closed'|'full'|'cancelled'|'ended'|'unavailable'
     */
    public function registrationState(): string
    {
        return match (true) {
            $this->status === 'cancelled' => 'cancelled',
            $this->status === 'completed' => 'ended',
            $this->status !== 'published' => 'unavailable',
            (bool) $this->allow_external_registration && ! empty($this->external_registration_url) => 'external',
            ! $this->registration_required => 'not_required',
            $this->registration_deadline !== null && now()->gt($this->registration_deadline) => 'closed',
            ($this->ends_at ?? $this->starts_at)?->isPast() ?? false => 'ended',
            $this->capacity !== null && $this->spotsLeft() === 0 => 'full',
            default => 'open',
        };
    }

    public function registrationStateLabel(): string
    {
        return match ($this->registrationState()) {
            'open' => 'Registration open',
            'external' => 'Register with the organiser',
            'not_required' => 'No registration needed',
            'closed' => 'Registration closed',
            'full' => 'Event full',
            'cancelled' => 'Cancelled',
            'ended' => 'Event has ended',
            default => 'Registration unavailable',
        };
    }
}
