<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

final class OrganisationRolePermissions
{
    /** Exact admin route names available in routes/web.php; deliberately no wildcard grants. */
    public static function allowed(): array
    {
        return [
            'admin.dashboard', 'admin.roles.index', 'admin.roles.store', 'admin.roles.update', 'admin.roles.destroy',
            'admin.users.index', 'admin.users.store', 'admin.users.update', 'admin.users.destroy',
            'admin.user-organisation-roles.index', 'admin.user-organisation-roles.store', 'admin.user-organisation-roles.show', 'admin.user-organisation-roles.update', 'admin.user-organisation-roles.destroy',
            'admin.organisation-units.index', 'admin.organisation-units.store', 'admin.organisation-units.update', 'admin.organisation-units.destroy',
            'admin.content.index', 'admin.content.store', 'admin.content.update', 'admin.content.destroy', 'admin.events.index', 'admin.events.store', 'admin.events.update', 'admin.events.destroy',
            'admin.life-groups.index', 'admin.life-groups.store', 'admin.life-groups.update', 'admin.life-groups.destroy', 'admin.courses.index', 'admin.courses.store', 'admin.courses.update', 'admin.courses.destroy',
            'admin.media.index', 'admin.media.store', 'admin.media.update', 'admin.media.destroy', 'admin.church-locations.index', 'admin.church-locations.store', 'admin.church-locations.update', 'admin.church-locations.destroy',
            'admin.donations.index', 'admin.reports.index', 'admin.moderation.index', 'admin.prayer.index', 'admin.settings.index', 'admin.settings.update',
        ];
    }

    /** Plain names for each admin area, in the order the role form lists them. */
    public const AREAS = [
        'dashboard' => 'Dashboard',
        'content' => 'News and content',
        'events' => 'Events',
        'courses' => 'Courses',
        'life-groups' => 'Life groups',
        'media' => 'Media library',
        'organisation-units' => 'Church units',
        'church-locations' => 'Church locations',
        'users' => 'Users',
        'user-organisation-roles' => 'Role assignments',
        'roles' => 'Roles',
        'donations' => 'Donations',
        'reports' => 'Reports',
        'moderation' => 'Moderation',
        'prayer' => 'Prayer requests',
        'settings' => 'Site settings',
    ];

    /** The columns of the role form. "Edit" in Settings means saving the settings. */
    public const ACTIONS = ['view' => 'View', 'add' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete'];

    private const ACTION_OF = ['index' => 'view', 'show' => 'view', 'store' => 'add', 'update' => 'edit', 'destroy' => 'delete'];

    /**
     * The allowed permissions grouped for the role form:
     * [area => ['label' => 'Events', 'actions' => ['view' => [route, ...], 'add' => [...]]]].
     * The first route of an action is the checkbox value; the rest come with it (see expand()).
     */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::allowed() as $route) {
            $parts = explode('.', $route);
            $area = $parts[1];
            $action = self::ACTION_OF[$parts[2] ?? 'index'] ?? 'view';
            $groups[$area] ??= ['label' => self::AREAS[$area] ?? ucwords(str_replace('-', ' ', $area)), 'actions' => []];
            $groups[$area]['actions'][$action][] = $route;
        }
        $position = function (string $area): int {
            $index = array_search($area, array_keys(self::AREAS), true);

            return $index === false ? 99 : $index;
        };
        uksort($groups, fn ($a, $b) => $position($a) <=> $position($b));

        return $groups;
    }

    /**
     * Fills in what a ticked box implies: the other routes of the same action
     * (View on assignments also opens one), and View for any area where the role can
     * add, edit or delete, since those are done from the area's page.
     */
    public static function expand(array $permissions): array
    {
        $chosen = array_values(array_intersect(array_map('strval', $permissions), self::allowed()));
        foreach (self::groups() as $group) {
            $hasAny = false;
            foreach ($group['actions'] as $routes) {
                if (array_intersect($routes, $chosen)) {
                    $chosen = array_merge($chosen, $routes);
                    $hasAny = true;
                }
            }
            if ($hasAny && isset($group['actions']['view'])) {
                $chosen = array_merge($chosen, $group['actions']['view']);
            }
        }

        return array_values(array_unique($chosen));
    }

    /** "Events: view, add · Users: view" for the roles table. */
    public static function summary(array $permissions): string
    {
        $parts = [];
        foreach (self::groups() as $group) {
            $actions = array_keys(array_filter($group['actions'], fn ($routes) => (bool) array_intersect($routes, $permissions)));
            if ($actions) {
                $parts[] = $group['label'].': '.implode(', ', array_map(fn ($a) => strtolower(self::ACTIONS[$a]), $actions));
            }
        }

        return implode(' · ', $parts);
    }
}
