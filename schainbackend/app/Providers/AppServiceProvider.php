<?php

namespace App\Providers;

use App\Support\AdminAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // exists: and unique: rules only see the current company (2026-12-30).
        $this->app->extend('validation.presence', fn ($verifier, $app) => new \App\Support\CompanyPresenceVerifier($app['db']));

        // A production server never runs in debug mode (2026-12-23).
        \App\Support\ProductionSafety::apply($this->app);

        // A frontend on another origin may read the special password switch
        // (App\Support\SpecialPassword) off the API's responses.
        config(['cors.exposed_headers' => array_values(array_unique([
            ...(array) config('cors.exposed_headers', []),
            \App\Support\SpecialPassword::REQUIRED_HEADER,
        ]))]);
    }

    public function boot(): void
    {
        Passport::tokensExpireIn(now()->addHours(24));
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::personalAccessTokensExpireIn(now()->addHours(24));

        // Admin console tokens carry this scope (App\Support\AdminAccess).
        // Passport refuses to issue a scope it hasn't been told about.
        Passport::tokensCan([
            AdminAccess::SCOPE => 'Administer SchainsERP: users, roles, items, settings and the audit log',
            \App\Support\MasterAccess::SCOPE => 'Manage the companies and their admins',
        ]);

        // POST /api/v1/admin/login and /api/v1/master/login: 5 tries a minute per username and IP,
        // 20 a minute per IP across usernames.
        foreach (['admin-login', 'master-login'] as $limiter) {
            RateLimiter::for($limiter, function (Request $request) use ($limiter) {
                $tooMany = fn (Request $request, array $headers) => response()->json([
                    'success' => false,
                    'message' => 'Too many sign-in attempts. Please wait a minute and try again.',
                ], 429, $headers);

                return [
                    Limit::perMinute(5)
                        ->by("{$limiter}:" . Str::lower((string) $request->input('user_name')) . '|' . $request->ip())
                        ->response($tooMany),
                    Limit::perMinute(20)
                        ->by("{$limiter}-ip:" . $request->ip())
                        ->response($tooMany),
                ];
            });
        }

        \App\Models\StockDetails::observe(\App\Observers\StockDetailsObserver::class);
        \App\Models\StockInDetail::observe(\App\Observers\StockInDetailObserver::class);
    }
}
