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
        'course_id',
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
        'receipt_emailed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A successful payment for a membership fee records the contribution,
        // however the success arrived (callback, status check or reconcile).
        static::saved(function (Donation $donation): void {
            if ($donation->membership_fee_id && ($donation->wasRecentlyCreated || $donation->wasChanged('status'))) {
                app(MembershipContributions::class)->recordFromDonation($donation);
            }

            // A confirmed tuition payment releases the course certificate if it was waiting.
            if ($donation->course_id && ($donation->wasRecentlyCreated || $donation->wasChanged('status'))
                && \App\Services\Payments\DonationReceipts::isPaid($donation)) {
                $id = $donation->id;
                \Illuminate\Support\Facades\DB::afterCommit(function () use ($id): void {
                    $fresh = Donation::query()->find($id);
                    if ($fresh) {
                        app(\App\Services\Courses\CourseTuition::class)->paymentConfirmed($fresh);
                    }
                });
            }

            // Email the receipt once the payment is confirmed (callback, status check, reconcile or admin).
            if (($donation->wasRecentlyCreated || $donation->wasChanged('status')) && \App\Services\Payments\DonationReceipts::isPaid($donation)) {
                $id = $donation->id;
                \Illuminate\Support\Facades\DB::afterCommit(function () use ($id): void {
                    $fresh = Donation::query()->find($id);
                    if ($fresh) {
                        app(\App\Services\Payments\DonationReceipts::class)->sendOnce($fresh);
                    }
                });
            }
        });
    }

    private static ?bool $hasFeeColumn = null;

    /** False until the migration that links payments to membership fees has run. */
    public static function tracksContributions(): bool
    {
        if (self::$hasFeeColumn === null) {
            try {
                self::$hasFeeColumn = \Illuminate\Support\Facades\Schema::hasColumn('donations', 'membership_fee_id');
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$hasFeeColumn;
    }

    /** Gifts only: leaves out membership contributions and course tuition. */
    public function scopeGifts(Builder $query): Builder
    {
        if (self::tracksContributions()) {
            $query->whereNull($query->qualifyColumn('membership_fee_id'));
        }
        if (\App\Services\Courses\CourseTuition::tracked()) {
            $query->whereNull($query->qualifyColumn('course_id'));
        }

        return $query;
    }

    /** Course tuition payments only. */
    public function scopeTuition(Builder $query): Builder
    {
        return \App\Services\Courses\CourseTuition::tracked()
            ? $query->whereNotNull($query->qualifyColumn('course_id'))
            : $query->whereRaw('1 = 0');
    }

    public function isTuition(): bool
    {
        return $this->course_id !== null;
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Online payments of membership contributions only. */
    public function scopeContributions(Builder $query): Builder
    {
        return self::tracksContributions()
            ? $query->whereNotNull($query->qualifyColumn('membership_fee_id'))
            : $query->whereRaw('1 = 0');
    }

    /** A merchant code / bank transfer payment the member has sent, not yet checked by an admin. */
    public function isAwaitingConfirmation(): bool
    {
        return $this->status === 'pending' && \App\Services\Payments\ManualPayments::isManualDonation($this);
    }

    public function isContribution(): bool
    {
        return $this->membership_fee_id !== null;
    }

    /**
     * Why a payment failed, for admins: the error from starting it, or the provider's own message
     * when the provider failed it later (prompt declined, timed out, not enough balance).
     */
    public function failureReason(): ?string
    {
        $response = is_array($this->gateway_response) ? $this->gateway_response : [];
        if (filled($response['error'] ?? null)) {
            return (string) $response['error'];
        }
        if (! in_array($this->status, ['failed', 'cancelled'], true)) {
            return null;
        }
        foreach (['statusMessage', 'status_message', 'message', 'reason', 'error_description', 'description'] as $key) {
            $value = data_get($response, $key);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return 'The provider marked this payment as failed without giving a reason. Check the transaction in the provider dashboard using the reference.';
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
