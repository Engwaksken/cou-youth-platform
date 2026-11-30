<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SafeguardingConcern extends Model
{
    public const CATEGORIES = [
        'abuse' => 'Abuse or harm by an adult',
        'inappropriate_contact' => 'Inappropriate contact or messages',
        'bullying' => 'Bullying or harassment',
        'self_harm' => 'Someone may hurt themselves',
        'online_safety' => 'Something unsafe online or in the app',
        'other' => 'Something else that worries me',
    ];

    public const STATUSES = ['new', 'in_review', 'closed'];

    /** How each status reads to the person who made the report. */
    public const REPORTER_STATUSES = [
        'new' => ['Received', 'Waiting for a safeguarding officer to pick it up.'],
        'in_review' => ['Being looked into', 'A safeguarding officer is working on it.'],
        'closed' => ['Closed', 'The officers have finished handling this report.'],
    ];

    protected $fillable = [
        'reporter_user_id', 'organisation_unit_id', 'category', 'urgent', 'about', 'description',
        'contact_ok', 'status', 'officer_notes', 'handled_by', 'closed_at',
    ];

    // Details are encrypted at rest; only safeguarding officers can read them in the dashboard.
    protected $casts = [
        'urgent' => 'boolean',
        'contact_ok' => 'boolean',
        'about' => 'encrypted',
        'description' => 'encrypted',
        'officer_notes' => 'encrypted',
        'closed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (SafeguardingConcern $concern): void {
            do {
                $reference = 'SC-'.Str::upper(Str::random(6));
            } while (static::query()->where('reference', $reference)->exists());

            $concern->reference = $reference;
        });
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
