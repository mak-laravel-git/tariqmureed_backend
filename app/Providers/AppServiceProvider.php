<?php

namespace App\Providers;

use App\Enums\RoleEnum;
use App\Support\ConfigureMail;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureSpatiePermissions();
        ConfigureMail::apply();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // The site is only served over https behind the proxy, which talks plain http to the container.
        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
                ? Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : null,
        );
    }

    /**
     * Rate limiters used by the API routes.
     *
     *  - "api":  general limit per authenticated user or IP, higher for reads than for writes.
     *  - "auth": brute-force protection for login, keyed by email + IP.
     *  - "ad-events": advertisement views and clicks, keyed by visitor and by sender.
     *  - "visits": page views for the analytics page, keyed the same way.
     */
    protected function configureRateLimiting(): void
    {
        // The website's own server reads from the API for every visitor and crawler, all from one address, so reads
        // get far more room than writes. A refused read would show a visitor an empty or "not found" page.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute($request->isMethodSafe() ? 3000 : 120)
            ->by(($request->isMethodSafe() ? 'read|' : 'write|').($request->user()?->getAuthIdentifier() ?: $request->ip())));

        RateLimiter::for('auth', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(strtolower((string) $request->input('email')).'|'.$request->ip()));

        // The website's server forwards these and names the visitor; the second limit caps any one sender.
        RateLimiter::for('ad-events', fn (Request $request): array => [
            Limit::perMinute(60)->by('ad-visitor|'.($request->header('X-Visitor-Ip') ?: $request->ip())),
            Limit::perMinute(1200)->by('ad-sender|'.$request->ip()),
        ]);

        RateLimiter::for('visits', fn (Request $request): array => [
            Limit::perMinute(120)->by('visit-visitor|'.($request->header('X-Visitor-Ip') ?: $request->ip())),
            Limit::perMinute(6000)->by('visit-sender|'.$request->ip()),
        ]);
    }

    /**
     * Configure permissions.
     */
    protected function configureSpatiePermissions(): void
    {
        Gate::before(function ($user, $ability) {
            return $user->hasRole(RoleEnum::SUPER_ADMIN->value) ? true : null;
        });
    }
}
