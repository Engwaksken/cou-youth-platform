<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A device-bound public key for biometric sign-in in the mobile app. The
 * private key never leaves the phone's secure hardware; the phone unlocks it
 * with the fingerprint or face check and signs a one-time server challenge.
 */
class DeviceCredential extends Model
{
    protected $fillable = ['user_id', 'device_id', 'name', 'public_key', 'algorithm', 'last_used_at'];

    protected $hidden = ['public_key'];

    protected $casts = ['last_used_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (DeviceCredential $credential): void {
            $credential->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
