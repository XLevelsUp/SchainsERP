<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The admin console's API (admins create users and assign them to
        // heads), kept apart from the app's (App\Support\AdminAccess).
        // Route names get an `admin.` prefix so they never collide with the
        // app's identically named resources (items.index and so on).
        then: function () {
            Route::middleware('api')
                ->prefix('api/v1/admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // The master console: companies and their admins (2026-12-30).
            Route::middleware('api')
                ->prefix('api/v1/master')
                ->name('master.')
                ->group(base_path('routes/master.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every API response says whether the special password is asked for
        // (App\Support\SpecialPassword), so the frontend follows .env.
        $middleware->appendToGroup('api', \App\Http\Middleware\AnnounceSpecialPassword::class);

        $middleware->alias([
            // Sets the signed-in account's company; right after auth on every app and admin route.
            'company' => \App\Http\Middleware\EnsureCompany::class,
            'master.session' => \App\Http\Middleware\EnsureMasterSession::class,
            'act.as.head' => \App\Http\Middleware\EnsureCanActAsHead::class,
            'head.only' => \App\Http\Middleware\EnsureHead::class,
            // The company group's pages: an admin's special password on every load (2026-12-02).
            'company.password' => \App\Http\Middleware\EnsureCompanyPassword::class,
            // App: deleting asks for the signed-in user's login password (2026-12-08).
            'login.password' => \App\Http\Middleware\EnsureLoginPassword::class,
            // Admin console (routes/admin.php).
            'admin.session' => \App\Http\Middleware\EnsureAdminSession::class,
            'admin.audit' => \App\Http\Middleware\LogAdminAction::class,
            'special.password' => \App\Http\Middleware\RequireSpecialPassword::class,
            'user.profile' => \App\Http\Middleware\ApplyUserFormProfile::class,
            // App: the one user creation left there (Add Retailer).
            'quick.add.customer' => \App\Http\Middleware\EnsureQuickAddCustomer::class,
            // App: a feature the signed-in user's permissions don't allow.
            'user.permission' => \App\Http\Middleware\EnsureUserPermission::class,
            // App: ends the session of a user whose role was switched off.
            'app.session' => \App\Http\Middleware\EnsureAppSession::class,
            // App: a cash action the other party's role doesn't allow (2026-12-19).
            'cash.action' => \App\Http\Middleware\EnsureCashActionAllowed::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => abort(response()->json([
            'success' => false,
            'message' => 'Unauthenticated.'
        ], 401)));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
