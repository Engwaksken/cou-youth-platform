<?php

declare(strict_types=1);

namespace App\Services\Progress;

use App\Models\OrganisationUnit;
use App\Models\User;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which young people a leader may follow, and the filters on the progress list.
 * Leaders see youth whose local church or diocese is within their own units;
 * super admins see everyone. Shared by the admin website and the mobile API.
 */
final class YouthProgressScope
{
    public const LEARNING_FILTERS = [
        'none' => 'No courses yet',
        'in_progress' => 'Has a course in progress',
        'completed' => 'Finished a course',
    ];

    public const AGE_GROUPS = ['teen' => 'Teens', 'youth' => 'Youth', 'young_adult' => 'Young adults'];

    public function __construct(private readonly HierarchyScopeService $scope) {}

    /** @return array{q: string, diocese_id: int, age: string, learning: string} */
    public function filters(Request $request): array
    {
        $age = (string) $request->query('age', '');
        $learning = (string) $request->query('learning', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'diocese_id' => $request->integer('diocese_id'),
            'age' => array_key_exists($age, self::AGE_GROUPS) ? $age : '',
            'learning' => array_key_exists($learning, self::LEARNING_FILTERS) ? $learning : '',
        ];
    }

    /** Youth members this leader may see, narrowed by the filters. Aborts 403 for a diocese outside their units. */
    public function query(User $leader, array $filters): Builder
    {
        $isSuper = $this->scope->isSuperAdmin($leader);
        $allowed = $isSuper ? collect() : $this->scope->allowedUnitIds($leader);

        if ($filters['diocese_id'] > 0 && ! $isSuper && ! $allowed->contains($filters['diocese_id'])) {
            abort(403);
        }

        return User::query()
            ->whereHas('youthProfile', function (Builder $profile) use ($isSuper, $allowed, $filters): void {
                if (! $isSuper) {
                    $profile->where(fn ($q) => $q->whereIn('organisation_unit_id', $allowed)->orWhereIn('diocese_id', $allowed));
                }
                $profile
                    ->when($filters['diocese_id'] > 0, fn ($q) => $q->where('diocese_id', $filters['diocese_id']))
                    ->when($filters['age'] !== '', fn ($q) => $q->where('age_category', $filters['age']));
            })
            ->when($filters['q'] !== '', function (Builder $q) use ($filters): void {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(fn ($match) => $match->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($filters['learning'] === 'none', fn ($q) => $q->whereNotExists(fn ($e) => $e->from('course_enrolments')->whereColumn('course_enrolments.user_id', 'users.id')))
            ->when($filters['learning'] === 'in_progress', fn ($q) => $q->whereExists(fn ($e) => $e->from('course_enrolments')->whereColumn('course_enrolments.user_id', 'users.id')->whereNull('completed_at')))
            ->when($filters['learning'] === 'completed', fn ($q) => $q->whereExists(fn ($e) => $e->from('course_enrolments')->whereColumn('course_enrolments.user_id', 'users.id')->whereNotNull('completed_at')));
    }

    /** Headline numbers for the youth in a (filtered) query. */
    public function stats(Builder $youth): array
    {
        $ids = (clone $youth)->select('users.id');

        return [
            'youth' => (clone $youth)->count(),
            'enrolled' => DB::table('course_enrolments')->whereIn('user_id', $ids)->distinct()->count('user_id'),
            'completed' => DB::table('course_enrolments')->whereIn('user_id', $ids)->whereNotNull('completed_at')->distinct()->count('user_id'),
            'certificates' => DB::table('course_certificates')->whereIn('user_id', $ids)->count(),
            'active_week' => DB::table('youth_checkins')->whereIn('user_id', $ids)->where('checked_in_on', '>=', now()->subDays(6)->toDateString())->distinct()->count('user_id'),
        ];
    }

    /** @return Collection<int, OrganisationUnit> Dioceses the leader may filter by. */
    public function dioceses(User $leader): Collection
    {
        $isSuper = $this->scope->isSuperAdmin($leader);

        return OrganisationUnit::query()
            ->where('type', 'diocese')
            ->when(! $isSuper, fn ($q) => $q->whereIn('id', $this->scope->allowedUnitIds($leader)))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function canView(User $leader, User $member): bool
    {
        if ($this->scope->isSuperAdmin($leader)) {
            return true;
        }

        $profile = $member->youthProfile;
        $allowed = $this->scope->allowedUnitIds($leader);

        return $profile !== null
            && ($allowed->contains((int) $profile->organisation_unit_id) || $allowed->contains((int) $profile->diocese_id));
    }
}
