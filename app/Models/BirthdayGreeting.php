<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One birthday greeting to one member for one year, and how it was delivered. */
class BirthdayGreeting extends Model
{
    protected $fillable = ['user_id', 'organisation_unit_id', 'year', 'birthday_on', 'status', 'in_app', 'push_devices', 'sms_status', 'email_status', 'error', 'sent_by', 'sent_at'];

    protected $casts = ['birthday_on' => 'date', 'sent_at' => 'datetime', 'in_app' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organisationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    /** Channels that actually reached the member, for display. */
    public function channels(): array
    {
        return array_keys(array_filter([
            'App' => $this->in_app,
            'Push' => $this->push_devices > 0,
            'SMS' => $this->sms_status === 'sent',
            'Email' => $this->email_status === 'sent',
        ]));
    }
}
