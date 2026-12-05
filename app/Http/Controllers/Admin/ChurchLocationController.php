<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChurchLocation;
use App\Models\OrganisationUnit;
use App\Services\Access\HierarchyScopeService;
use App\Services\Notifications\PlatformUpdateNotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ChurchLocationController extends Controller
{
    public function __construct(
        private PlatformUpdateNotificationService $updates,
        private HierarchyScopeService $scope,
    ) {}

    public function index(Request $request)
    {
        $base = ChurchLocation::query();
        $this->scope->scopeQuery($base, $request->user());

        $query = (clone $base)->with('organisationUnit')->latest();
        if ($request->filled('q')) {
            $search = trim((string) $request->q);
            $query->where(function ($builder) use ($search): void {
                // The church's name lives on its organisation unit; church_locations has no name column.
                $builder->where('address', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('organisationUnit', fn ($unit) => $unit->where('name', 'like', "%{$search}%"));
            });
        }
        if ($request->filled('organisation_unit_id')) {
            $unitId = $request->integer('organisation_unit_id');
            abort_unless($this->scope->canManage($request->user(), $unitId), 403);
            $query->where('organisation_unit_id', $unitId);
        }
        if ($request->filled('coordinates')) {
            $request->coordinates === 'mapped'
                ? $query->whereNotNull('latitude')->whereNotNull('longitude')
                : $query->where(fn ($builder) => $builder->whereNull('latitude')->orWhereNull('longitude'));
        }

        $allowedUnitIds = $this->scope->allowedUnitIds($request->user());
        $units = OrganisationUnit::query()
            ->when(! $this->scope->isSuperAdmin($request->user()), fn ($builder) => $builder->whereIn('id', $allowedUnitIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $stats = [
            'total' => (clone $base)->count(),
            'mapped' => (clone $base)->whereNotNull('latitude')->whereNotNull('longitude')->count(),
            'with_youth_times' => (clone $base)->whereNotNull('youth_fellowship_times')->where('youth_fellowship_times', '!=', '')->count(),
            'with_contact' => (clone $base)->where(function ($builder): void {
                $builder->whereNotNull('phone')->orWhereNotNull('email');
            })->count(),
        ];

        $chart = (clone $base)
            ->join('organisation_units', 'organisation_units.id', '=', 'church_locations.organisation_unit_id')
            ->selectRaw('organisation_units.type as label, COUNT(*) as total')
            ->groupBy('organisation_units.type')
            ->pluck('total', 'label');

        return view('admin.church_locations.index', [
            'items' => $query->paginate(12)->withQueryString(),
            'units' => $units,
            'stats' => $stats,
            'chart' => $chart,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->authoriseUnit($request, (int) $data['organisation_unit_id']);
        $location = ChurchLocation::create($data);

        $this->updates->notifyYouth(
            'Church location added: '.$location->name,
            'A Church of Uganda location has been added or made available in the Church Locator.',
            route('public.churches'),
            $location->organisation_unit_id,
            'all',
            $request->user()?->id,
        );

        return back()->with('success', 'Church location added.');
    }

    public function update(Request $request, ChurchLocation $churchLocation)
    {
        $this->authoriseUnit($request, $churchLocation->organisation_unit_id);
        $data = $this->validated($request, $churchLocation);
        $this->authoriseUnit($request, (int) $data['organisation_unit_id']);
        $churchLocation->update($data);

        $this->updates->notifyYouth(
            'Church location updated: '.$churchLocation->name,
            'Church location, contact or fellowship information has been updated.',
            route('public.churches'),
            $churchLocation->organisation_unit_id,
            'all',
            $request->user()?->id,
        );

        return back()->with('success', 'Church location updated.');
    }

    public function destroy(Request $request, ChurchLocation $churchLocation)
    {
        $this->authoriseUnit($request, $churchLocation->organisation_unit_id);
        $name = $churchLocation->name;
        $unitId = $churchLocation->organisation_unit_id;
        $churchLocation->delete();

        $this->updates->notifyYouth(
            'Church location removed: '.$name,
            'This location is no longer available in the Church Locator.',
            route('public.churches'),
            $unitId,
            'all',
            $request->user()?->id,
        );

        return back()->with('success', 'Church location deleted.');
    }

    private function authoriseUnit(Request $request, int $unitId): void
    {
        if (! $this->scope->canManage($request->user(), $unitId)) {
            abort(403);
        }
    }

    private function validated(Request $request, ?ChurchLocation $location = null): array
    {
        return $request->validate([
            // One location per church; its name comes from the church unit.
            'organisation_unit_id' => ['required', 'exists:organisation_units,id', Rule::unique('church_locations', 'organisation_unit_id')->ignore($location?->id)],
            'address' => 'nullable|string|max:500',
            // Both or neither, and inside Uganda: a swapped pair would put the church thousands of km
            // away and break "Churches near me".
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                $lng = $request->input('longitude');
                if (! is_numeric($value) || ! is_numeric($lng)) {
                    return;
                }
                [$latMin, $latMax] = \App\Services\Organisation\ChurchImport::LAT_RANGE;
                [$lngMin, $lngMax] = \App\Services\Organisation\ChurchImport::LNG_RANGE;
                $inside = fn (float $la, float $lo): bool => $la >= $latMin && $la <= $latMax && $lo >= $lngMin && $lo <= $lngMax;
                if (! $inside((float) $value, (float) $lng)) {
                    $fail($inside((float) $lng, (float) $value)
                        ? 'The latitude and longitude look swapped. In Uganda the latitude is small (about -1.5 to 4.2) and the longitude about 29.5 to 35.'
                        : 'That location is outside Uganda. Copy the coordinates from Google Maps, for example 0.3136, 32.5811.');
                }
            }],
            'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180',
            'service_times' => 'nullable|string|max:1000',
            'youth_fellowship_times' => 'nullable|string|max:1000',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:190',
        ], [
            'organisation_unit_id.unique' => 'This church already has a location. Edit that one instead.',
        ], ['organisation_unit_id' => 'church unit']);
    }
}
