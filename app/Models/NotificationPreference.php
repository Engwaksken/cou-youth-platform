<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class NotificationPreference extends Model
{
    public const EMAIL_FREQUENCIES = ['instant' => 'As they happen', 'daily' => 'Daily summary', 'weekly' => 'Weekly summary'];

    protected $guarded = [];

    protected $casts = [
        'in_app' => 'boolean', 'push' => 'boolean', 'email' => 'boolean',
        'events' => 'boolean', 'discipleship' => 'boolean', 'opportunities' => 'boolean', 'donations' => 'boolean',
        'life_groups' => 'boolean', 'missions' => 'boolean', 'general' => 'boolean',
        'quiet_hours' => 'boolean', 'email_digest_sent_at' => 'datetime', 'birthdays' => 'boolean',
    ];

    /** The member's settings, created with the column defaults (everything on) the first time they are needed. */
    public static function forUser(int $userId): self
    {
        $preferences = self::query()->firstOrCreate(['user_id' => $userId]);

        return $preferences->wasRecentlyCreated ? $preferences->refresh() : $preferences;
    }

    private static ?bool $hasPersonalSettings = null;

    /**
     * Whether the general / quiet-hours / summary columns exist yet. If a deploy skipped `migrate`,
     * those settings are left out instead of breaking every notification.
     */
    public static function hasPersonalSettings(): bool
    {
        return self::$hasPersonalSettings ??= \Illuminate\Support\Facades\Schema::hasColumns(
            'notification_preferences',
            ['general', 'quiet_hours', 'quiet_start', 'quiet_end', 'email_frequency', 'email_digest_sent_at'],
        );
    }

    /** Members' local time zone: quiet hours and summary emails follow it, not the server's UTC clock. */
    public static function timezone(): string
    {
        return (string) config('cou_youth.engagement_timezone', 'Africa/Kampala');
    }

    /** True when quiet hours are on and the given moment (default now) falls inside them. Handles windows past midnight. */
    public function inQuietHours(?CarbonInterface $at = null): bool
    {
        if (! $this->quiet_hours) {
            return false;
        }

        $now = Carbon::instance($at ?? now())->setTimezone(self::timezone())->format('H:i');
        $start = (string) ($this->quiet_start ?: '21:00');
        $end = (string) ($this->quiet_end ?: '07:00');

        if ($start === $end) {
            return false;
        }

        return $start < $end
            ? $now >= $start && $now < $end
            : $now >= $start || $now < $end;
    }

    public function sendsInstantEmail(): bool
    {
        return ($this->email_frequency ?: 'instant') === 'instant';
    }
}
