<?php

declare(strict_types=1);

namespace App\View\Components\Admin;

use App\Models\OrganisationUnit;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Church unit picker for admin forms. Lists only the units the signed-in admin may
 * manage, labelled with the unit's level. "All Church" (no unit) is offered only to
 * super admins, because scoped admins cannot save records without a unit.
 */
final class UnitSelect extends Component
{
    public Collection $units;

    public bool $allowAll;

    public function __construct(
        HierarchyScopeService $scope,
        public string $name = 'organisation_unit_id',
        public mixed $selected = null,
        public string $label = 'Church unit',
        public string $allLabel = 'All Church',
        public bool $required = false,
        public bool $filter = false,
    ) {
        // Cached on the request: one page can render this picker in dozens of edit modals.
        $attributes = request()->attributes;
        if (! $attributes->has('admin.unit-select')) {
            $user = auth()->user();
            $isSuper = $scope->isSuperAdmin($user);
            $attributes->set('admin.unit-select', [
                'super' => $isSuper,
                'units' => OrganisationUnit::query()
                    ->when(! $isSuper, fn ($q) => $q->whereIn('id', $scope->allowedUnitIds($user)))
                    ->orderBy('name')
                    ->get(['id', 'name', 'type']),
            ]);
        }

        ['super' => $isSuper, 'units' => $this->units] = $attributes->get('admin.unit-select');

        // A filter dropdown always needs an "any" choice; a form field only for super admins.
        $this->allowAll = $filter || ($isSuper && ! $required);
    }

    public function typeLabel(?string $type): string
    {
        return $type ? ucwords(str_replace('_', ' ', $type)) : '';
    }

    public function render(): View
    {
        return view('components.admin.unit-select');
    }
}
