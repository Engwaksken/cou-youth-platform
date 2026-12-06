<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChurchLocation;
use App\Models\OrganisationUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Church locations for the app.
 *
 *   ?q=         every word must match the church, its parish / archdeaconry / diocese, or an address
 *   ?lat=&lng=  nearest churches first, each with distance_km
 */
class ChurchLocatorController extends Controller
{
    /** Search radii tried in turn until enough churches are found nearby. */
    private const RADII_KM = [10, 25, 50, 100, 250, 600];

    public function index(Request $request)
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $perPage = (int) ($data['per_page'] ?? 20);

        $query = ChurchLocation::query()->with('organisationUnit.parent.parent.parent');
        $this->search($query, trim((string) ($data['q'] ?? '')));

        if (isset($data['lat'], $data['lng'])) {
            return response()->json($this->nearest($query, (float) $data['lat'], (float) $data['lng'], $perPage));
        }

        $page = $query
            ->orderBy(OrganisationUnit::query()->select('name')->whereColumn('organisation_units.id', 'church_locations.organisation_unit_id'))
            ->paginate($perPage)
            ->withQueryString();
        $page->getCollection()->transform(fn (ChurchLocation $location) => $this->json($location));

        return response()->json($page);
    }

    private function search(Builder $query, string $term): void
    {
        foreach (preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $named = fn (Builder $unit) => $unit->where('name', 'like', $like);

            $query->where(fn (Builder $q) => $q
                ->where('address', 'like', $like)
                ->orWhereHas('organisationUnit', fn (Builder $unit) => $unit
                    ->where('name', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhereHas('parent', fn (Builder $p) => $named($p)
                        ->orWhereHas('parent', fn (Builder $pp) => $named($pp)
                            ->orWhereHas('parent', $named)))));
        }
    }

    /** Nearest churches with coordinates, widening the radius until enough are found. */
    private function nearest(Builder $query, float $lat, float $lng, int $limit): array
    {
        $rows = collect();
        foreach (self::RADII_KM as $radius) {
            $latRange = [$lat - $radius / 111.32, $lat + $radius / 111.32];
            $lngDelta = $radius / max(1.0, 111.32 * cos(deg2rad($lat)));
            $lngRange = [$lng - $lngDelta, $lng + $lngDelta];

            $rows = (clone $query)
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $own) => $own->whereBetween('latitude', $latRange)->whereBetween('longitude', $lngRange))
                    ->orWhere(fn (Builder $inherited) => $inherited
                        ->whereNull('latitude')
                        ->whereHas('organisationUnit', fn (Builder $u) => $u->whereBetween('latitude', $latRange)->whereBetween('longitude', $lngRange))))
                ->limit(500)
                ->get()
                ->map(fn (ChurchLocation $location) => $this->json($location, $lat, $lng))
                ->filter(fn (array $row) => $row['distance_km'] !== null && $row['distance_km'] <= $radius)
                ->sortBy('distance_km')
                ->values();

            if ($rows->count() >= min(5, $limit)) {
                break;
            }
        }

        $rows = $rows->take($limit)->values();

        return [
            'data' => $rows,
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => $limit,
            'total' => $rows->count(),
            'near' => ['lat' => $lat, 'lng' => $lng],
        ];
    }

    private function json(ChurchLocation $location, ?float $lat = null, ?float $lng = null): array
    {
        $unit = $location->organisationUnit;
        $parents = [];
        for ($p = $unit?->parent; $p; $p = $p->relationLoaded('parent') ? $p->parent : null) {
            $parents[$p->type] ??= $p->name;
        }

        $latitude = $location->latitude ?? $unit?->latitude;
        $longitude = $location->longitude ?? $unit?->longitude;

        return [
            ...$location->toArray(),
            'name' => $location->name,
            'address' => $location->address ?: $unit?->address,
            'contact_phone' => $location->contact_phone ?: $location->phone ?: $unit?->phone,
            'contact_email' => $location->contact_email ?: $location->email ?: $unit?->email,
            'latitude' => $latitude !== null ? (float) $latitude : null,
            'longitude' => $longitude !== null ? (float) $longitude : null,
            'parish' => $parents['parish'] ?? null,
            'archdeaconry' => $parents['archdeaconry'] ?? null,
            'diocese' => $parents['diocese'] ?? null,
            'distance_km' => $lat !== null && $lng !== null && $latitude !== null && $longitude !== null
                ? round($this->haversine($lat, $lng, (float) $latitude, (float) $longitude), 2)
                : null,
        ];
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
