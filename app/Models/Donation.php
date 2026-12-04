<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Finance\MembershipContributions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Donation extends Model
{
    protected $fillable = [
        'reference',
        'campaign_id',
        'membership_fee_id',
        'user_id',
        'payment_gateway_id',
        'diocese_id',
        'amount',
        'currency',
        'status',
        'is_anonymous',
        'donor_name',
        'donor_email',
        'donor_phone',
        'external_transaction_id',
        'receipt_number',
        'gateway_response',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_anonymous' => 'boolean',
        'gateway_response' => 'array',
        'paid_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A successful payment for a membership fee records the contribution,
        // however the success arrived (callback, status check or reconcile).
        static::saved(function (Donation $donation): void {
            if ($donation->membership_fee_id && ($donation->wasRecentlyCreated || $donation->wasChanged('status'))) {
                app(MembershipContributions::class)->recordFromDonation($donation);
            }
        });
    }

    /** Gifts only: leaves out online payments of membership contributions. */
    public function scopeGifts(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('membership_fee_id'));
    }

    /** Online payments of membership contributions only. */
    public function scopeContributions(Builder $query): Builder
    {
        return $query->whereNotNull($query->qualifyColumn('membership_fee_id'));
    }

    public function isContribution(): bool
    {
        return $this->membership_fee_id !== null;
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(DonationCampaign::class, 'campaign_id');
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function diocese(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class, 'diocese_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
