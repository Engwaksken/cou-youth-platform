<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * How long people stay signed in, set in Admin > Settings > Security.
 *
 * session.lifetime is how many minutes without activity end a session; each page or app
 * request starts the count again. Until an admin chooses, it is at least 8 hours, because
 * the old 2-hour default signed people out in the middle of their work.
 */
final class SignInTimeouts
{
    public const DEFAULT_SESSION_MINUTES = 480;

    /** Choices offered in Settings, in minutes. */
    public const SESSION_CHOICES = [120 => '2 hours', 240 => '4 hours', 480 => '8 hours', 720 => '12 hours', 1440 => '1 day', 4320 => '3 days', 10080 => '1 week'];

    public const STEP_UP_CHOICES = [15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours'];

    private const CACHE_KEY = 'sign_in_timeouts';

    /** Called while the app boots, before the session starts. */
    public static function apply(): void
    {
        $saved = self::saved();

        config([
            'session.lifetime' => $saved['session'] ?? max((int) config('session.lifetime'), self::DEFAULT_SESSION_MINUTES),
        ]);
        if ($saved['step_up'] !== null) {
            config(['cou_auth.step_up.minutes' => $saved['step_up']]);
        }
    }

    /** @return array{session: ?int, step_up: ?int} */
    public static function saved(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn (): array => [
                'session' => self::pick(SiteSetting::get('session_lifetime'), self::SESSION_CHOICES),
                'step_up' => self::pick(SiteSetting::get('step_up_minutes'), self::STEP_UP_CHOICES),
            ]);
        } catch (Throwable) {
            return ['session' => null, 'step_up' => null];
        }
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function pick(mixed $value, array $choices): ?int
    {
        return is_numeric($value) && array_key_exists((int) $value, $choices) ? (int) $value : null;
    }
}
