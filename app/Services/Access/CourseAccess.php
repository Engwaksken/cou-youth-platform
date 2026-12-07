<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may work on a course in the admin. Admins follow the church hierarchy as
 * before; a tutor may work on the courses they are assigned to: lessons,
 * quizzes, assignments and learners, but not the course's settings.
 */
final class CourseAccess
{
    public const TUTOR_ROLE = 'tutor';

    public function __construct(private HierarchyScopeService $scope) {}

    /** Course ids the user teaches. */
    public function tutorCourseIds(?User $user): Collection
    {
        if (! $user || ! Schema::hasTable('course_tutors')) {
            return collect();
        }

        return DB::table('course_tutors')->where('user_id', $user->id)->pluck('course_id')->map(fn ($id) => (int) $id);
    }

    /** Whether the user's only CMS role is Tutor. */
    public function isTutorOnly(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        $roles = $user->organisationRoles()->where('is_active', true)->whereIn('role', User::CMS_ROLES)->pluck('role')->unique();

        return $roles->isNotEmpty() && $roles->every(fn ($role) => $role === self::TUTOR_ROLE);
    }

    public function isTutorOf(?User $user, Course $course): bool
    {
        return $user !== null && $this->hasTutorRole($user) && $this->tutorCourseIds($user)->contains((int) $course->id);
    }

    /** Lessons, quizzes, assignments and learners. */
    public function canTeach(?User $user, Course $course): bool
    {
        return $this->canManageSettings($user, $course) || $this->isTutorOf($user, $course);
    }

    /** Title, publishing, tuition, department and tutors: admins only. */
    public function canManageSettings(?User $user, Course $course): bool
    {
        // A tutor's role may name a church unit; that alone gives no say over courses there.
        if ($this->isTutorOnly($user)) {
            return false;
        }
        $unitId = $course->organisation_unit_id === null ? null : (int) $course->organisation_unit_id;

        return $this->scope->canManage($user, $unitId);
    }

    /** Courses the user can see in the admin: their hierarchy's, plus the ones they teach. */
    public function scopeQuery(Builder $query, ?User $user): Builder
    {
        if ($this->scope->isSuperAdmin($user)) {
            return $query;
        }
        $units = $this->isTutorOnly($user) ? collect() : $this->scope->allowedUnitIds($user);
        $taught = $user && $this->hasTutorRole($user) ? $this->tutorCourseIds($user) : collect();

        return $query->where(function (Builder $q) use ($units, $taught): void {
            $q->whereIn($q->qualifyColumn('organisation_unit_id'), $units)
                ->orWhereIn($q->qualifyColumn('id'), $taught);
        });
    }

    private function hasTutorRole(User $user): bool
    {
        return $user->organisationRoles()->where('is_active', true)->where('role', self::TUTOR_ROLE)->exists();
    }
}
