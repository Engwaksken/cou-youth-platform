<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Active local churches with the diocese each one sits in, worked out by
 * walking up the church structure (church → parish → archdeaconry → diocese).
 */
final class LocalChurches
{
    /**
     * @return Collection<int, object{id: int, name: string, diocese_id: int, parish: ?string}>
     */
    public static function all(): Collection
    {
        $units = DB::table('organisation_units')
            ->where('is_active', true)
            ->get(['id', 'parent_id', 'type', 'name'])
            ->keyBy('id');

        $dioceseFor = static function ($unit) use ($units): ?int {
            $seen = [];
            while ($unit && ! isset($seen[$unit->id])) {
                $seen[$unit->id] = true;
                if ($unit->type === 'diocese') {
                    return (int) $unit->id;
                }
                $unit = $unit->parent_id ? $units->get($unit->parent_id) : null;
            }

            return null;
        };

        return $units->filter(fn ($unit) => $unit->type === 'local_church')
            ->map(function ($unit) use ($units, $dioceseFor) {
                $parent = $unit->parent_id ? $units->get($unit->parent_id) : null;

                return (object) [
                    'id' => (int) $unit->id,
                    'name' => $unit->name,
                    'diocese_id' => $dioceseFor($unit),
                    // Many churches share a name ("St Paul's"), so lists show the parish too.
                    'parish' => $parent && $parent->type !== 'diocese' ? $parent->name : null,
                ];
            })
            ->filter(fn ($unit) => $unit->diocese_id !== null)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** @return Collection<int, object{id: int, name: string, diocese_id: int, parish: ?string}> */
    public static function inDiocese(int $dioceseId): Collection
    {
        return self::all()->where('diocese_id', $dioceseId)->values();
    }

    /** Whether the church is active and in the given diocese. */
    public static function belongsTo(int $churchId, int $dioceseId): bool
    {
        $church = self::all()->firstWhere('id', $churchId);

        return $church !== null && (int) $church->diocese_id === $dioceseId;
    }
}
