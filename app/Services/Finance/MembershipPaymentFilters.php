<?php

declare(strict_types=1);

namespace App\Services\Finance;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Filters for the membership payments list: diocese, church and period.
 * The same filters drive the list, its totals and the payment counts.
 */
final class MembershipPaymentFilters
{
    /** Unit types a member or payment can belong to as "their church". */
    public const CHURCH_TYPES = ['parish', 'local_church', 'fellowship', 'chaplaincy', 'institution'];

    public const PERIODS = [
        'all' => 'All time',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_quarter' => 'This quarter',
        'this_year' => 'This year',
        'last_year' => 'Last year',
        'custom' => 'Custom dates',
    ];

    public readonly ?int $dioceseId;

    public readonly ?int $churchId;

    public readonly string $period;

    public readonly ?Carbon $from;

    public readonly ?Carbon $to;

    public function __construct(Request $request)
    {
        $this->dioceseId = $request->integer('diocese_id') ?: null;
        $this->churchId = $request->integer('church_id') ?: null;

        $period = (string) $request->query('period', 'all');
        // Dates typed in without choosing "Custom dates" still count.
        if (! array_key_exists($period, self::PERIODS) || ($period === 'all' && ($request->filled('from') || $request->filled('to')))) {
            $period = $request->filled('from') || $request->filled('to') ? 'custom' : 'all';
        }
        $this->period = $period;

        [$from, $to] = $this->range($request);
        if ($from && $to && $from->greaterThan($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }
        $this->from = $from;
        $this->to = $to;
    }

    /** Restrict a membership_fee_payments query (aliased as $alias) to the filters. */
    public function apply(Builder $query, string $alias = 'p'): Builder
    {
        return $query
            ->when($this->dioceseId, fn ($q) => $q->where($alias.'.diocese_id', $this->dioceseId))
            ->when($this->churchId, fn ($q) => $q->where($alias.'.organisation_unit_id', $this->churchId))
            ->when($this->from, fn ($q) => $q->where($alias.'.paid_at', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->where($alias.'.paid_at', '<=', $this->to));
    }

    public function active(): bool
    {
        return $this->dioceseId !== null || $this->churchId !== null || $this->from !== null || $this->to !== null;
    }

    /** "1 Jan 2026 – 31 Dec 2026", or the period's name when it has no dates. */
    public function periodLabel(): string
    {
        if (! $this->from && ! $this->to) {
            return self::PERIODS['all'];
        }

        return ($this->from?->format('j M Y') ?? 'Start').' – '.($this->to?->format('j M Y') ?? 'today');
    }

    /**
     * Active churches with the diocese each sits under, for the church picker.
     *
     * @return Collection<int, object{id:int, name:string, type:string, diocese_id:?int}>
     */
    public static function churchOptions(): Collection
    {
        $units = DB::table('organisation_units')->get(['id', 'parent_id', 'type', 'name', 'is_active'])->keyBy('id');

        $dioceseOf = function (object $unit) use ($units): ?int {
            for ($depth = 0; $unit && $depth < 10; $depth++) {
                if ($unit->type === 'diocese') {
                    return (int) $unit->id;
                }
                $unit = $unit->parent_id ? $units->get($unit->parent_id) : null;
            }

            return null;
        };

        return $units
            ->filter(fn ($unit) => $unit->is_active && in_array($unit->type, self::CHURCH_TYPES, true))
            ->map(fn ($unit) => (object) [
                'id' => (int) $unit->id,
                'name' => $unit->name,
                'type' => $unit->type,
                'diocese_id' => $dioceseOf($unit),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function range(Request $request): array
    {
        $now = now();

        return match ($this->period) {
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [$now->copy()->startOfQuarter(), $now->copy()->endOfQuarter()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'last_year' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            'custom' => [
                rescue(fn () => $request->date('from'), null, false)?->startOfDay(),
                rescue(fn () => $request->date('to'), null, false)?->endOfDay(),
            ],
            default => [null, null],
        };
    }
}
