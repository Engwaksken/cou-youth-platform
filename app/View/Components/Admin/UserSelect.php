<?php

declare(strict_types=1);

namespace App\View\Components\Admin;

use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Picks a person by name for admin forms (e.g. a mission coordinator or life group leader).
 *  - pool "staff": people with an active admin role.
 *  - pool "members": staff plus youth members.
 * Scoped admins only see people in the church units they manage.
 */
final class UserSelect extends Component
{
    public const LIMIT = 1000;

    public Collection $users;

    public bool $truncated;

    public string $inputId;

    public function __construct(
        HierarchyScopeService $scope,
        public string $name,
        public mixed $selected = null,
        public string $label = 'Person',
        public string $pool = 'staff',
        public string $emptyLabel = 'None',
    ) {
        $this->pool = $pool === 'members' ? 'members' : 'staff';
        $cacheKey = 'admin.user-select.'.$this->pool;
        $attributes = request()->attributes;

        if (! $attributes->has($cacheKey)) {
            $viewer = auth()->user();
            $isSuper = $scope->isSuperAdmin($viewer);
            $unitIds = $isSuper ? null : $scope->allowedUnitIds($viewer);

            $query = User::query()
                ->where(function ($q) use ($unitIds): void {
                    $q->whereHas('organisationRoles', function ($roles) use ($unitIds): void {
                        $roles->where('is_active', true)->whereIn('role', User::CMS_ROLES);
                        if ($unitIds !== null) {
                            $roles->whereIn('organisation_unit_id', $unitIds);
                        }
                    });

                    if ($this->pool === 'members') {
                        $q->orWhereIn('id', YouthProfile::query()
                            ->when($unitIds !== null, fn ($p) => $p->whereIn('organisation_unit_id', $unitIds))
                            ->select('user_id'));
                    }
                })
                ->orderBy('name');

            $users = $query->limit(self::LIMIT + 1)->get(['id', 'name', 'email']);
            $attributes->set($cacheKey, ['users' => $users->take(self::LIMIT)->values(), 'truncated' => $users->count() > self::LIMIT]);
        }

        ['users' => $this->users, 'truncated' => $this->truncated] = $attributes->get($cacheKey);

        // Keep the current choice visible even if that person is outside the list
        // (for example, a coordinator who has since lost their admin role).
        if ($selected !== null && $selected !== '' && ! $this->users->contains('id', (int) $selected)) {
            $current = User::query()->whereKey($selected)->first(['id', 'name', 'email']);
            if ($current) {
                $this->users = $this->users->prepend($current);
            }
        }

        $this->inputId = 'user-select-'.str_replace(['[', ']'], '-', $name).'-'.uniqid();
    }

    public function render(): View
    {
        return view('components.admin.user-select');
    }
}
