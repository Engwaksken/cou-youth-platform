<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\PageText;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(PageText::class);

        // A passkey check counts as two-step sign-in and as a fresh step-up confirmation.
        $this->app->singleton(\Laravel\Passkeys\Contracts\PasskeyLoginResponse::class, \App\Http\Responses\PasskeyLoginRedirect::class);
        $this->app->singleton(\Laravel\Passkeys\Contracts\PasskeyConfirmationResponse::class, \App\Http\Responses\PasskeyConfirmationRedirect::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Our own page links: Laravel's default needs Tailwind classes the deployed CSS build does not have.
        Paginator::defaultView('pagination.default');
        Paginator::defaultSimpleView('pagination.simple');

        $this->configureRateLimiters();

        // Sign-in timeouts chosen in Admin > Settings > Security (must run before the session starts).
        \App\Services\Auth\SignInTimeouts::apply();

        // @pageText('home.hero_title') prints editable public-page wording (escaped).
        Blade::directive('pageText', fn (string $expression): string => "<?php echo \\App\\Support\\PageText::render({$expression}); ?>");

        View::composer('*', function ($view): void {
            try {
                $systemName = \App\Models\SiteSetting::get('system_name', 'Church of Uganda Youth Platform') ?: 'Church of Uganda Youth Platform';
                $logo = \App\Models\SiteSetting::get('logo');
                $favicon = \App\Models\SiteSetting::get('favicon');
            } catch (\Throwable $e) {
                $systemName = 'Church of Uganda Youth Platform';
                $logo = null;
                $favicon = null;
            }

            if (! is_string($logo) || $logo === '' || ! Storage::disk('public')->exists($logo)) {
                $logo = null;
            }

            if (! is_string($favicon) || $favicon === '' || ! Storage::disk('public')->exists($favicon)) {
                $favicon = null;
            }

            $view->with('system_name', $systemName);
            $view->with('logo', $logo);
            $view->with('favicon', $favicon);
        });
    }

    private function configureRateLimiters(): void
    {
        RateLimiter::for('youth-login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($this->requestIdentity($request, 'email')));

        RateLimiter::for('admin-login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($this->requestIdentity($request, 'email')));

        RateLimiter::for('registration', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($request->ip()));

        RateLimiter::for('password-recovery', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($this->requestIdentity($request, 'email')));

        RateLimiter::for('otp-request', fn (Request $request): Limit => Limit::perMinute(3)
            ->by($this->requestIdentity($request, 'email')));

        RateLimiter::for('otp-verify', fn (Request $request): Limit => Limit::perMinute(10)
            ->by($this->requestIdentity($request, 'email')));

        // Event sign-ups. Members are limited per account. Guests registering through an
        // event's QR link are limited per contact detail, with a looser per-network ceiling
        // so a room of people on one parish Wi-Fi can still register together.
        RateLimiter::for('event-registration', function (Request $request): array {
            if ($request->user()) {
                return [Limit::perMinute(5)->by('event-reg:user:'.$request->user()->getAuthIdentifier())];
            }

            $contact = strtolower(trim((string) ($request->input('phone') ?: $request->input('email') ?: $request->input('name', ''))));

            return [
                Limit::perMinute(3)->by('event-reg:guest:'.sha1($contact).'|'.$request->ip()),
                Limit::perMinute(20)->by('event-reg:ip:'.$request->ip()),
            ];
        });
    }

    private function requestIdentity(Request $request, string $field): string
    {
        // Signed-in requests (phone verification, two-step, step-up) are limited per account,
        // so members sharing one network (a school or parish Wi-Fi) do not block each other.
        if ($request->user()) {
            return 'user:'.$request->user()->getAuthIdentifier();
        }

        $value = strtolower(trim((string) $request->input($field, '')));

        return ($value !== '' ? $value : 'anonymous').'|'.$request->ip();
    }
}
