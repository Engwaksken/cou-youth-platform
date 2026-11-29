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
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'registration_deadline' => 'datetime',
        'target_age_categories' => 'array',
        'registration_required' => 'boolean',
        'allow_external_registration' => 'boolean',
        'fee' => 'decimal:2',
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

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }
}
