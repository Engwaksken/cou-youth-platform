<?php

declare(strict_types=1);

namespace App\View\Components\Admin;

use App\Models\User;
use App\Models\YouthProfile;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Picks a person by name for admin forms (e.g. a mission coordinator or life group leader).
 *  - pool "staff": people with an active admin role.
 *  - pool "members": staff plus youth members.
 *  - pool "youth": youth members only (for example, a mentee).
 *  - pool "mentors": staff plus youth members who are not teens.
 * Scoped admins only see people in the church units they manage.
 */
final class UserSelect extends Component
{
    public const LIMIT = 1000;

    public const POOLS = ['staff', 'members', 'youth', 'mentors'];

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
        public bool $required = false,
    ) {
        $this->pool = in_array($pool, self::POOLS, true) ? $pool : 'staff';
        $cacheKey = 'admin.user-select.'.$this->pool;
        $attributes = request()->attributes;

        if (! $attributes->has($cacheKey)) {
            $viewer = auth()->user();
            $unitIds = $scope->isSuperAdmin($viewer) ? null : $scope->allowedUnitIds($viewer)->all();

            $query = self::poolQuery($this->pool, $unitIds)->orderBy('name');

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

    /**
     * People in a pool, limited to the given church units (null means every unit).
     *
     * @param  list<int>|null  $unitIds
     */
    public static function poolQuery(string $pool, ?array $unitIds): Builder
    {
        $staff = function ($q) use ($unitIds): void {
            $q->whereHas('organisationRoles', function ($roles) use ($unitIds): void {
                $roles->where('is_active', true)->whereIn('role', User::CMS_ROLES);
                if ($unitIds !== null) {
                    $roles->whereIn('organisation_unit_id', $unitIds);
                }
            });
        };
        $youth = fn (bool $adultsOnly) => YouthProfile::query()
            ->when($unitIds !== null, fn ($p) => $p->whereIn('organisation_unit_id', $unitIds))
            ->when($adultsOnly, fn ($p) => $p->where(fn ($a) => $a->whereNull('age_category')->orWhere('age_category', '!=', 'teen')))
            ->select('user_id');

        return User::query()->where(function ($q) use ($pool, $staff, $youth): void {
            match ($pool) {
                'youth' => $q->whereIn('id', $youth(false)),
                'members' => $q->where($staff)->orWhereIn('id', $youth(false)),
                'mentors' => $q->where($staff)->orWhereIn('id', $youth(true)),
                default => $q->where($staff),
            };
        })->when($pool === 'mentors', fn ($q) => $q->whereDoesntHave('youthProfile', fn ($p) => $p->where('age_category', 'teen')));
    }

    public function render(): View
    {
        return view('components.admin.user-select');
    }
}
