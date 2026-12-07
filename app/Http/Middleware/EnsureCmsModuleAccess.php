<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class EnsureCmsModuleAccess
{
    /** @var list<string> */
    private const SUPER_ADMIN_ONLY_PATTERNS = [
        'admin.users.*',
        'admin.roles.*',
        'admin.permissions.*',
        'admin.user-roles.*',
        'admin.role-assignments.*',
        'admin.user-organisation-roles.*',
        // Activity logs expose every user's sign-ins and IP addresses.
        'admin.activity-logs.*',
        // Public-page wording is the organisation's official voice.
        'admin.page-content.texts.*',
        // Social media accounts hold access tokens to the official handles.
        'admin.social.accounts.*',
    ];

    /** Pages every CMS user may open: they only ever act on the signed-in account. */
    private const SELF_SERVICE_PATTERNS = [
        'admin.profile.*',
    ];

    /** @var list<string> */
    private const HIERARCHY_ADMIN_ROLES = [
        'provincial_admin',
        'diocesan_admin',
        'archdeaconry_admin',
        'parish_admin',
        'local_church_admin',
    ];

    /** @var list<string> */
    private const HIERARCHY_ADMIN_PATTERNS = [
        'admin.dashboard',
        'admin.organisation-units.*',
        'admin.content.*',
        'admin.events.*',
        'admin.missions.*',
        'admin.life-groups.*',
        'admin.courses.*',
        'admin.quizzes.*',
        'admin.academy.*',
        'admin.surveys.*',
        'admin.feedback.*',
        'admin.work-plans.*',
        'admin.annual-themes.*',
        'admin.calendar.*',
        'admin.media.*',
        'admin.online-services.*',
        'admin.church-locations.*',
        'admin.prayer.*',
        'admin.moderation.*',
        'admin.comments.*',
        'admin.reports.*',
        'admin.youth-progress.*',
        'admin.birthdays.*',
        'admin.guardian-consents.*',
        'admin.notifications.*',
        'admin.page-content.*',
        'admin.bulk.*',
    ];

    /** @var array<string, list<string>> */
    private const ROLE_ROUTE_PATTERNS = [
        'content_manager' => [
            'admin.dashboard',
            'admin.content.*',
            'admin.courses.*',
            'admin.quizzes.*',
            // Departments are shared by every church, so not for hierarchy admins.
            'admin.course-departments.*',
            'admin.academy.*',
            'admin.surveys.*',
            'admin.feedback.*',
            'admin.media.*',
            'admin.online-services.*',
            'admin.notifications.*',
            'admin.page-content.*',
            'admin.bulk.*',
            'admin.social.index',
            'admin.social.posts.*',
            'admin.daily-verse.*',
            'admin.certificate-templates.*',
        ],
        'events_manager' => [
            'admin.dashboard',
            'admin.events.*',
            'admin.missions.*',
        ],
        'mission_coordinator' => [
            'admin.dashboard',
            'admin.missions.*',
        ],
        'safeguarding_officer' => [
            'admin.dashboard',
            'admin.guardian-consents.*',
            'admin.safeguarding-concerns.*',
            'admin.feedback.*',
            'admin.prayer.*',
            'admin.moderation.*',
            'admin.comments.*',
        ],
        'finance_admin' => [
            'admin.dashboard',
            'admin.work-plans.*',
            'admin.annual-themes.*',
            'admin.calendar.*',
            'admin.donations.*',
            'admin.payment-gateways.*',
            'admin.membership-fees.*',
            'admin.financial-reports.*',
            'admin.reports.*',
        ],
        // Tutors work on the courses assigned to them; the controllers check which.
        // They cannot create, edit the settings of, or delete courses.
        'tutor' => [
            'admin.dashboard',
            'admin.courses.index',
            'admin.courses.lessons.*',
            'admin.courses.quizzes.*',
            'admin.courses.assignments.*',
            'admin.courses.learners',
            'admin.quizzes.*',
        ],
        'donations_manager' => [
            'admin.dashboard',
            'admin.donations.*',
            'admin.payment-gateways.*',
            'admin.financial-reports.*',
        ],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $routeName = (string) optional($request->route())->getName();
        $decision = $this->decide($user, $routeName);

        if ($decision === 'super_admin_only') {
            abort(403, 'Only an active super administrator can manage users, roles, activity logs and page text.');
        }

        abort_unless($decision === 'allow', 403, 'You do not have permission to access this CMS module.');

        return $next($request);
    }

    /** Whether this user may open the given CMS route (e.g. "admin.youth-progress.index"). */
    public function allows(User $user, string $routeName): bool
    {
        return $this->decide($user, $routeName) === 'allow';
    }

    /** @return 'allow'|'deny'|'super_admin_only' */
    private function decide(User $user, string $routeName): string
    {
        // The mobile API's admin routes follow the same rules as the admin website.
        if (str_starts_with($routeName, 'api.v1.')) {
            $routeName = substr($routeName, strlen('api.v1.'));
        }

        $roles = $user->organisationRoles()
            ->where('is_active', true)
            ->get(['role', 'permissions']);
        $isSuper = $roles->contains(fn ($assignment): bool => $assignment->role === 'super_admin');

        if ($this->matchesAny($routeName, self::SUPER_ADMIN_ONLY_PATTERNS)) {
            return $isSuper ? 'allow' : 'super_admin_only';
        }

        if ($isSuper || $this->matchesAny($routeName, self::SELF_SERVICE_PATTERNS)) {
            return 'allow';
        }

        if ($routeName === '') {
            return 'deny';
        }

        if ($roles->contains(fn ($assignment): bool => in_array($assignment->role, self::HIERARCHY_ADMIN_ROLES, true))
            && $this->matchesAny($routeName, self::HIERARCHY_ADMIN_PATTERNS)) {
            return 'allow';
        }

        foreach ($roles as $assignment) {
            if ($this->matchesAny($routeName, self::ROLE_ROUTE_PATTERNS[$assignment->role] ?? [])) {
                return 'allow';
            }

            $permissions = is_array($assignment->permissions) ? $assignment->permissions : [];
            if ($this->matchesAny($routeName, $this->literalPermissionPatterns($permissions))) {
                return 'allow';
            }
        }

        return 'deny';
    }

    /** @param array<int, mixed> $patterns */
    private function matchesAny(string $routeName, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (! is_string($pattern) || $pattern === '') {
                continue;
            }

            if ($pattern === '*' || Str::is($pattern, $routeName)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, mixed> $permissions
     * @return list<string>
     */
    private function literalPermissionPatterns(array $permissions): array
    {
        return array_values(array_filter(
            $permissions,
            static fn ($permission): bool => is_string($permission)
                && $permission !== ''
                && ! str_contains($permission, '*')
                && ! str_contains($permission, '?')
                && ! str_contains($permission, '[')
        ));
    }
}
