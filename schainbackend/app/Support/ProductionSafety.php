<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;

/**
 * Production safety (2026-12-23). The legacy site ran Yii's debug mode in
 * production: any error page showed the SQL, server paths and source code to
 * whoever opened it. Here a production server never runs in debug mode, even
 * if its .env says APP_DEBUG=true: errors answer "Server Error" and the
 * details go to the log only.
 */
class ProductionSafety
{
    public static function apply(Application $app): void
    {
        if ($app->environment('production') && config('app.debug')) {
            config(['app.debug' => false]);
        }
    }
}
