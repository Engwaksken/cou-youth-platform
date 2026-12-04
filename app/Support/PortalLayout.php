<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Which layout a shared page (news, Bible studies, devotions, churches, missions, events,
 * courses, life groups) renders in. A signed-in youth member stays inside their portal
 * with its menu; visitors and administrators see the public website.
 */
final class PortalLayout
{
    public static function inPortal(): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->hasCmsAccess();
    }

    public static function layout(): string
    {
        return self::inPortal() ? 'youth.layout' : 'public.layout';
    }

    public static function section(): string
    {
        return self::inPortal() ? 'youth_content' : 'content';
    }
}
