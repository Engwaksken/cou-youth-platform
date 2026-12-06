<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Donation;
use App\Models\OrganisationUnit;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Membership contributions a member pays online: which fees they owe, and
 * the payment row a successful online payment records against the fee.
 */
final class MembershipContributions
{
    /** The smallest online payment, unless less than that is left to pay. */
    public const MINIMUM = 100;

    /**
     * Active fees that apply to the member (organisation-wide, their church,
     * their diocese or a unit above them), with what is paid and still due.
     *
     * @return Collection<int, object>
     */
    public function feesFor(User $user): Collection
    {
        if (! Schema::hasTable('membership_fees') || ! Schema::hasColumn('donations', 'membership_fee_id')) {
            return collect();
        }

        $unitIds = $this->unitIdsFor($user);

        $fees = DB::table('membership_fees as f')
            ->leftJoin('organisation_units as ou', 'ou.id', '=', 'f.organisation_unit_id')
            ->where('f.is_active', true)
            ->where(fn ($query) => $query->whereNull('f.organisation_unit_id')->orWhereIn('f.organisation_unit_id', $unitIds))
            ->orderByDesc('f.year')
            ->orderBy('f.due_date')
            ->orderBy('f.name')
            ->get(['f.id', 'f.name', 'f.year', 'f.amount', 'f.currency', 'f.due_date', 'f.description', 'ou.name as organisation_name']);

        if ($fees->isEmpty()) {
            return $fees;
        }

        $paid = DB::table('membership_fee_payments')
            ->where('user_id', $user->id)
            ->where('status', 'paid')
            ->whereIn('membership_fee_id', $fees->pluck('id'))
            ->selectRaw('membership_fee_id, SUM(amount) as total')
            ->groupBy('membership_fee_id')
            ->pluck('total', 'membership_fee_id');

        return $fees->map(function (object $fee) use ($paid): object {
            $amount = (float) $fee->amount;
            $fee->amount = $amount;
            $fee->currency = strtoupper((string) $fee->currency);
            $fee->paid = (float) ($paid[$fee->id] ?? 0);
            $fee->remaining = max(0.0, round($amount - $fee->paid, 2));
            $fee->is_paid = $amount > 0 && $fee->remaining <= 0;
            $fee->minimum = min((float) self::MINIMUM, $fee->remaining);
            $fee->is_overdue = ! $fee->is_paid && $fee->due_date !== null && $fee->due_date < now()->toDateString();

            return $fee;
        })->values();
    }

    /** The member's fee by id when it applies to them, else null. */
    public function feeFor(User $user, int $feeId): ?object
    {
        return $this->feesFor($user)->firstWhere('id', $feeId);
    }

    /**
     * Checks an online payment for a fee: the fee applies to the member, is
     * not fully paid, and the amount fits what is left in the fee's currency.
     *
     * @throws ValidationException
     */
    public function checkPayment(User $user, int $feeId, float $amount, string $currency): object
    {
        $fee = $this->feeFor($user, $feeId);

        if (! $fee) {
            throw ValidationException::withMessages([
                'membership_fee_id' => 'This contribution is not open for payment on your account.',
            ]);
        }

        if ($fee->is_paid || $fee->remaining <= 0) {
            throw ValidationException::withMessages([
                'membership_fee_id' => 'You have already paid this contribution in full. Thank you.',
            ]);
        }

        if (strtoupper($currency) !== $fee->currency) {
            throw ValidationException::withMessages([
                'currency' => sprintf('This contribution is paid in %s.', $fee->currency),
            ]);
        }

        if ($amount > $fee->remaining) {
            throw ValidationException::withMessages([
                'amount' => sprintf('You have %s %s left to pay on this contribution.', $fee->currency, number_format($fee->remaining)),
            ]);
        }

        if ($amount < $fee->minimum) {
            throw ValidationException::withMessages([
                'amount' => sprintf('The smallest payment is %s %s.', $fee->currency, number_format($fee->minimum)),
            ]);
        }

        return $fee;
    }

    /** The fee as the app and portal show it. */
    public function toApi(object $fee): array
    {
        return [
            'id' => (int) $fee->id,
            'name' => $fee->name,
            'year' => (int) $fee->year,
            'organisation' => $fee->organisation_name,
            'description' => $fee->description,
            'currency' => $fee->currency,
            'amount' => $fee->amount,
            'paid' => $fee->paid,
            'remaining' => $fee->remaining,
            'minimum' => $fee->minimum,
            'due_date' => $fee->due_date,
            'is_paid' => $fee->is_paid,
            'is_overdue' => $fee->is_overdue,
        ];
    }

    /**
     * Records the contribution once a payment for a fee succeeds. Safe to call
     * again: one payment row per online payment. Test payments never count.
     */
    public function recordFromDonation(Donation $donation): void
    {
        if (! $donation->membership_fee_id
            || ! in_array((string) $donation->status, ['successful', 'paid', 'completed'], true)
            || ! Schema::hasColumn('membership_fee_payments', 'donation_id')) {
            return;
        }

        if (DB::table('membership_fee_payments')->where('donation_id', $donation->id)->exists()) {
            return;
        }

        $user = $donation->user;
        $donation->loadMissing('gateway:id,name');

        $row = [
            'membership_fee_id' => $donation->membership_fee_id,
            'donation_id' => $donation->id,
            'user_id' => $donation->user_id,
            'member_name' => (string) ($user?->name ?: $donation->donor_name ?: 'Member'),
            'member_reference' => $user?->email,
            'amount' => $donation->amount,
            'currency' => $donation->currency,
            'payment_method' => mb_substr('Online: '.($donation->gateway?->name ?? 'payment'), 0, 50),
            'reference' => $donation->receipt_number ?: $donation->reference,
            'paid_at' => $donation->paid_at ?: now(),
            'status' => 'paid',
            'recorded_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $profile = $user?->youthProfile;

        if (Schema::hasColumn('membership_fee_payments', 'diocese_id')) {
            $row['diocese_id'] = $donation->diocese_id ?: $profile?->diocese_id;
        }

        // The member's church, so payments can be filtered by church.
        if (Schema::hasColumn('membership_fee_payments', 'organisation_unit_id')) {
            $row['organisation_unit_id'] = $profile?->organisation_unit_id;
        }

        DB::table('membership_fee_payments')->insertOrIgnore($row);
    }

    /** @return list<int> the member's church, diocese and every unit above them */
    private function unitIdsFor(User $user): array
    {
        $profile = $user->youthProfile;
        $ids = array_filter([(int) $profile?->organisation_unit_id, (int) $profile?->diocese_id]);
        $seen = [];

        foreach ($ids as $id) {
            $current = $id;
            for ($depth = 0; $current && $depth < 10 && ! isset($seen[$current]); $depth++) {
                $seen[$current] = true;
                $current = (int) OrganisationUnit::query()->whereKey($current)->value('parent_id');
            }
        }

        return array_keys($seen);
    }
}
