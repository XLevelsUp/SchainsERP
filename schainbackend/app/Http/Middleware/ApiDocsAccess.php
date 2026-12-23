<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Swagger pages (/docs, /api/documentation) map every endpoint of the
 * API. On a production server they answer 404 unless API_DOCS_PUBLIC=true
 * (2026-12-23, after the legacy site exposed its internals). Other
 * environments keep them, for development.
 */
class ApiDocsAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(app()->environment('production') && !config('app.api_docs_public'), 404);

        return $next($request);
    }
}
