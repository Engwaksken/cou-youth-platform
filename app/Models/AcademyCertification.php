<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademyCertification extends Model
{
    public const STATUSES = ['awaiting_signoff', 'certified', 'declined'];

    protected $fillable = ['academy_track_id', 'user_id', 'status', 'requested_at', 'signed_off_by', 'signed_off_at', 'notes', 'certificate_number'];

    protected $casts = ['requested_at' => 'datetime', 'signed_off_at' => 'datetime'];

    public function track(): BelongsTo
    {
        return $this->belongsTo(AcademyTrack::class, 'academy_track_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }
}
