<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrganisationUnit;
use App\Models\YouthProfile;
use App\Services\Access\HierarchyScopeService;
use App\Services\Insights\ProgressInsights;
use App\Services\Organisation\ChurchImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class OrganisationUnitController extends Controller
{
    public function __construct(private HierarchyScopeService $scope, private ProgressInsights $insights) {}

    public function index(Request $request): View
    {
        $base = OrganisationUnit::query();
        if (! $this->scope->isSuperAdmin($request->user())) {
            $base->whereIn('id', $this->scope->allowedUnitIds($request->user()));
        }

        $query = clone $base;
        $search = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', '');
        $status = (string) $request->query('status', '');
        $dioceseId = $request->integer('diocese_id') ?: null;

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($type !== '') {
            $query->where('type', $type);
        }
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($dioceseId !== null) {
            $dioceseUnitIds = $this->descendantIds($dioceseId);
            $query->whereIn('id', $dioceseUnitIds);
        }

        $allowedIds = $this->scope->allowedUnitIds($request->user());
        $allUnits = OrganisationUnit::query()->whereIn('id', $allowedIds)->where('is_active', true)->orderBy('name')->get();
        $visibleParentIds = $query->pluck('parent_id')->filter()->unique();
        $visibleParents = $visibleParentIds->isNotEmpty()
            ? OrganisationUnit::query()->whereIn('id', $visibleParentIds)->get()
            : collect();
        $allUnits = $allUnits->merge($visibleParents)->unique('id')->values();
        $dioceseFor = $this->dioceseResolver(OrganisationUnit::query()->get(['id', 'parent_id', 'type']));
        $parentUnits = $allUnits->map(fn (OrganisationUnit $unit) => (object) [
            'id' => $unit->id,
            'name' => $unit->name,
            'type' => $unit->type,
            'diocese_id' => $dioceseFor($unit),
        ]);

        return view('admin.organisation.index', [
            'units' => $query->with('parent')->orderBy('type')->orderBy('name')->paginate(12)->withQueryString(),
            'stats' => [
                'total' => (clone $base)->count(),
                'active' => (clone $base)->where('is_active', true)->count(),
                'dioceses' => (clone $base)->where('type', 'diocese')->count(),
                'local_churches' => (clone $base)->where('type', 'local_church')->count(),
            ],
            'charts' => $this->overviewCharts($base),
            'filters' => ['q' => $search, 'type' => $type, 'status' => $status, 'diocese_id' => $dioceseId],
            'parentUnits' => $parentUnits,
            'dioceses' => OrganisationUnit::query()->where('type', 'diocese')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'selectedDiocese' => $dioceseId,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', Rule::exists('organisation_units', 'id')->where('is_active', true)],
            'type' => 'required|in:province,diocese,archdeaconry,parish,local_church,fellowship,chaplaincy,institution',
            'diocese_picker' => ['required_if:type,local_church', 'nullable', 'integer', Rule::exists('organisation_units', 'id')->where('type', 'diocese')->where('is_active', true)],
            'name' => 'required|string|max:160',
            'code' => ['nullable', 'string', 'max:50', Rule::unique('organisation_units', 'code')],
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'is_active' => 'sometimes|boolean',
        ]);
        $data = $this->normaliseIds($data);

        if ($data['type'] === 'province' && ! $this->scope->isSuperAdmin($request->user())) {
            abort(403, 'Only a super administrator may create a province.');
        }

        $parent = null;
        if ($data['type'] === 'province') {
            if (! empty($data['parent_id'])) {
                throw ValidationException::withMessages(['parent_id' => 'A province cannot have a parent unit.']);
            }
        } else {
            $parent = $this->assertValidParent($data['type'], $data['parent_id'] ?? null);
            if (! $this->scope->canManage($request->user(), (int) $parent->id)) {
                abort(403, 'You may only add units below a church unit you manage.');
            }
            $data['parent_id'] = $parent->id;
        }
        if ($parent) {
            $this->assertDioceseSelection($data, $parent);
        }
        unset($data['diocese_picker']);

        $data['is_active'] = $data['is_active'] ?? true;
        OrganisationUnit::create($data);
        return back()->with('success', 'Church structure added successfully.');
    }

    public function update(Request $request, OrganisationUnit $organisationUnit)
    {
        if (! $this->scope->canManage($request->user(), $organisationUnit->id)) {
            abort(403);
        }

        $data = $request->validate([
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('organisation_units', 'id')->where('is_active', true)],
            'diocese_picker' => ['required_if:type,local_church', 'nullable', 'integer', Rule::exists('organisation_units', 'id')->where('type', 'diocese')->where('is_active', true)],
            'type' => 'sometimes|required|in:province,diocese,archdeaconry,parish,local_church,fellowship,chaplaincy,institution',
            'name' => 'required|string|max:160',
            'code' => ['nullable', 'string', 'max:50', Rule::unique('organisation_units', 'code')->ignore($organisationUnit->id)],
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'is_active' => 'boolean',
        ]);
        $data = $this->normaliseIds($data);

        $newType = $data['type'] ?? $organisationUnit->type;
        $typeChanged = $newType !== $organisationUnit->type;
        $parentChanged = array_key_exists('parent_id', $data)
            && (int) $data['parent_id'] !== (int) $organisationUnit->parent_id;
        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $organisationUnit->parent_id;
        if ($typeChanged && $organisationUnit->children()->exists()) {
            $this->assertChildrenRemainValid($newType, $organisationUnit);
        }
        if ($newType === 'province') {
            abort_unless($this->scope->isSuperAdmin($request->user()), 403);
            abort_if($parentId !== null, 422, 'A province cannot have a parent unit.');
        } else {
            $parent = $this->assertValidParent($newType, $parentId, $organisationUnit->id);
            if ($parentChanged || $typeChanged) {
                if ($parentChanged) {
                    abort_unless($this->scope->canManage($request->user(), (int) $parent->id), 403);
                }
                $this->assertDioceseSelection($data, $parent, $newType);
            }
            if ($parentChanged) {
                $data['parent_id'] = $parent->id;
            }
        }
        unset($data['diocese_picker']);
        $organisationUnit->update($data);

        return back()->with('success', 'Church structure updated successfully.');
    }

    public function destroy(Request $request, OrganisationUnit $organisationUnit)
    {
        if (! $this->scope->canManage($request->user(), $organisationUnit->id)) {
            abort(403);
        }

        abort_if($organisationUnit->children()->exists(), 422, 'Move or remove child units first.');
        $organisationUnit->delete();

        return back()->with('success', 'Church structure removed.');
    }

    /** The empty CSV template for the church import. */
    public function importTemplate()
    {
        return response(ChurchImport::template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="church-import-template.csv"',
        ]);
    }

    /** Add archdeaconries, parishes, churches and locations from a CSV file. */
    public function import(Request $request, ChurchImport $import): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,text/x-csv', 'extensions:csv,txt'],
            'dry_run' => ['sometimes', 'boolean'],
        ], [], ['file' => 'CSV file']);

        // A new upload replaces any file still waiting to be saved.
        $this->forgetCheckedFile($request);

        $file = $request->file('file');
        $read = $import->read($file->getRealPath());
        if ($read['errors'] !== []) {
            return back()->with('import_report', ['saved' => false, 'dry_run' => false, 'rows' => 0, 'errors' => $read['errors']]);
        }

        $dryRun = $request->boolean('dry_run');
        $report = $import->import($read['rows'], $request->user(), $dryRun);

        // A file that passed the check is kept so it can be saved with one
        // click, without choosing it again.
        $token = null;
        if ($dryRun && $report['errors'] === []) {
            $token = (string) Str::uuid();
            Storage::disk('local')->putFileAs(self::CHECKED_DIR, $file, $token.'.csv');
            $request->session()->put(self::CHECKED_KEY, [
                'token' => $token,
                'name' => $file->getClientOriginalName(),
                'checked_at' => now()->getTimestamp(),
            ]);
        }

        return back()->with('import_report', $this->reportFor($report, count($read['rows']), $dryRun, $token, $file->getClientOriginalName()));
    }

    /** Save the file that was just checked. */
    public function confirmImport(Request $request, ChurchImport $import): RedirectResponse
    {
        $request->validate(['token' => ['required', 'string']]);
        $checked = $request->session()->get(self::CHECKED_KEY);

        // The token has to match this session's checked file, and the check has to be recent.
        $valid = is_array($checked)
            && hash_equals((string) $checked['token'], (string) $request->input('token'))
            && now()->getTimestamp() - (int) $checked['checked_at'] <= self::CHECKED_TTL;
        $path = $valid ? self::CHECKED_DIR.'/'.$checked['token'].'.csv' : null;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            $this->forgetCheckedFile($request);

            return back()->with('import_report', [
                'saved' => false, 'dry_run' => false, 'rows' => 0,
                'errors' => ['That checked file has expired or was already saved. Upload it again.'],
            ]);
        }

        $read = $import->read(Storage::disk('local')->path($path));
        $report = $read['errors'] === []
            ? $import->import($read['rows'], $request->user())
            : ['saved' => false, 'errors' => $read['errors']];

        $this->forgetCheckedFile($request);

        return back()->with('import_report', $this->reportFor($report, count($read['rows']), false));
    }

    /** Where a checked file waits, and for how long (seconds). */
    private const CHECKED_DIR = 'church-imports';

    private const CHECKED_KEY = 'church_import_checked';

    private const CHECKED_TTL = 3600;

    private function forgetCheckedFile(Request $request): void
    {
        $checked = $request->session()->pull(self::CHECKED_KEY);
        if (is_array($checked) && preg_match('/^[0-9a-f-]{36}$/', (string) ($checked['token'] ?? ''))) {
            Storage::disk('local')->delete(self::CHECKED_DIR.'/'.$checked['token'].'.csv');
        }
    }

    private function reportFor(array $report, int $rows, bool $dryRun, ?string $token = null, ?string $fileName = null): array
    {
        $errors = $report['errors'] ?? [];

        return [
            ...$report,
            'dry_run' => $dryRun,
            'rows' => $rows,
            // Set when the file passed the check and can be saved with one click.
            'token' => $token,
            'file_name' => $token !== null ? $fileName : null,
            // A long list of errors would not fit on the page; the first 100 are enough to fix the file.
            'more_errors' => max(0, count($errors) - 100),
            'errors' => array_slice($errors, 0, 100),
        ];
    }

    /**
     * Form posts send ids as strings (or empty strings); this controller uses
     * strict types, so cast them to ?int before they reach typed helpers.
     */
    private function normaliseIds(array $data): array
    {
        foreach (['parent_id', 'diocese_picker'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = ($data[$key] === null || $data[$key] === '') ? null : (int) $data[$key];
            }
        }

        return $data;
    }

    private function assertValidParent(string $type, ?int $parentId, ?int $unitId = null): OrganisationUnit
    {
        if ($type === 'province') {
            if ($parentId !== null) {
                throw ValidationException::withMessages(['parent_id' => 'A province cannot have a parent unit.']);
            }
            throw ValidationException::withMessages(['parent_id' => 'A province does not require a parent unit.']);
        }
        if ($parentId === null) {
            throw ValidationException::withMessages(['parent_id' => 'Choose the parent church unit.']);
        }

        $parent = OrganisationUnit::query()->where('is_active', true)->find($parentId);
        if (! $parent || ! in_array($parent->type, $this->allowedParentTypes()[$type] ?? [], true)) {
            throw ValidationException::withMessages(['parent_id' => 'Choose a valid parent for this type of church unit.']);
        }

        if ($unitId !== null) {
            $cursor = $parent;
            $seen = [];
            while ($cursor && ! isset($seen[$cursor->id])) {
                if ((int) $cursor->id === $unitId) {
                    throw ValidationException::withMessages(['parent_id' => 'A church unit cannot be moved under itself or one of its descendants.']);
                }
                $seen[$cursor->id] = true;
                $cursor = $cursor->parent_id ? OrganisationUnit::query()->find($cursor->parent_id) : null;
            }
        }

        return $parent;
    }

    private function assertChildrenRemainValid(string $type, OrganisationUnit $unit): void
    {
        $allowedParentTypes = $this->allowedParentTypes();
        foreach ($unit->children()->get(['id', 'type', 'name']) as $child) {
            if (! in_array($type, $allowedParentTypes[$child->type] ?? [], true)) {
                throw ValidationException::withMessages([
                    'type' => 'This type change would make child unit "'.$child->name.'" invalid. Move the child first.',
                ]);
            }
        }
    }

    /** @return array<string, list<string>> */
    private function allowedParentTypes(): array
    {
        return [
            'diocese' => ['province'],
            'archdeaconry' => ['diocese'],
            'parish' => ['archdeaconry', 'diocese'],
            'local_church' => ['parish', 'diocese'],
            'fellowship' => ['local_church'],
            'chaplaincy' => ['diocese'],
            'institution' => ['diocese', 'province'],
        ];
    }

    private function assertDioceseSelection(array $data, OrganisationUnit $parent, ?string $type = null): void
    {
        if (($type ?? $data['type'] ?? null) !== 'local_church' && ! isset($data['diocese_picker'])) {
            return;
        }

        $units = OrganisationUnit::query()->get(['id', 'parent_id', 'type']);
        $dioceseFor = $this->dioceseResolver($units);
        $parentDiocese = $dioceseFor($parent);
        if (! $parentDiocese || (int) ($data['diocese_picker'] ?? 0) !== $parentDiocese) {
            throw ValidationException::withMessages(['parent_id' => 'Choose a parent unit within the selected diocese.']);
        }
    }

    /**
     * Charts for the Overview tab, over the units this admin may see.
     *
     * @return array{byType: list<array>, added: list<array>, unitsByDiocese: list<array>, youthByDiocese: list<array>}
     */
    private function overviewCharts($base): array
    {
        $units = (clone $base)->get(['id', 'parent_id', 'type', 'name']);
        $dioceseFor = $this->dioceseResolver(OrganisationUnit::query()->get(['id', 'parent_id', 'type']));
        $dioceseNames = OrganisationUnit::query()->where('type', 'diocese')->pluck('name', 'id');
        $label = fn (string $type): string => ucwords(str_replace('_', ' ', $type));

        $byType = $units->countBy('type')->sortDesc()
            ->map(fn (int $count, string $type) => ['label' => $label($type), 'value' => $count])
            ->values()->all();

        // Every unit below a diocese counts towards it; the diocese itself does not.
        $unitsByDiocese = $units->reject(fn ($unit) => $unit->type === 'diocese')
            ->map(fn ($unit) => $dioceseFor($unit))->filter()->countBy()->sortDesc()->take(8)
            ->map(fn (int $count, int $id) => ['label' => $dioceseNames[$id] ?? 'Unknown diocese', 'value' => $count])
            ->values()->all();

        $unitById = OrganisationUnit::query()->get(['id', 'parent_id', 'type'])->keyBy('id');
        $youthByDiocese = YouthProfile::query()->whereIn('organisation_unit_id', $units->pluck('id'))
            ->selectRaw('organisation_unit_id, COUNT(*) as total')->groupBy('organisation_unit_id')->pluck('total', 'organisation_unit_id')
            ->reduce(function (array $carry, $total, $unitId) use ($dioceseFor, $unitById): array {
                $dioceseId = $dioceseFor($unitById->get($unitId));
                if ($dioceseId !== null) {
                    $carry[$dioceseId] = ($carry[$dioceseId] ?? 0) + (int) $total;
                }

                return $carry;
            }, []);
        arsort($youthByDiocese);
        $youthByDiocese = collect($youthByDiocese)->take(8)
            ->map(fn (int $count, int $id) => ['label' => $dioceseNames[$id] ?? 'Unknown diocese', 'value' => $count])
            ->values()->all();

        return [
            'byType' => $byType,
            'added' => $this->insights->monthly(clone $base),
            'unitsByDiocese' => $unitsByDiocese,
            'youthByDiocese' => $youthByDiocese,
        ];
    }

    /** @param \Illuminate\Support\Collection<int, OrganisationUnit> $units */
    private function dioceseResolver($units): \Closure
    {
        $byId = $units->keyBy('id');

        return static function ($unit) use ($byId): ?int {
            $seen = [];
            while ($unit && ! isset($seen[$unit->id])) {
                $seen[$unit->id] = true;
                if ($unit->type === 'diocese') {
                    return (int) $unit->id;
                }
                $unit = $unit->parent_id ? $byId->get($unit->parent_id) : null;
            }

            return null;
        };
    }

    private function descendantIds(int $dioceseId): array
    {
        $frontier = collect([$dioceseId]);
        $all = $frontier;
        while ($frontier->isNotEmpty()) {
            $children = OrganisationUnit::query()->whereIn('parent_id', $frontier)->pluck('id');
            $frontier = $children->diff($all)->values();
            $all = $all->merge($frontier)->unique()->values();
        }

        return $all->all();
    }
}
