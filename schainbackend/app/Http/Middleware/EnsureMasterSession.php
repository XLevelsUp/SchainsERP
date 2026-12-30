<?php

namespace App\Http\Middleware;

use App\Models\Master;
use App\Support\CompanyContext;
use App\Support\MasterAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Master console routes: a master account's own token, and no company (so no company data). */
class EnsureMasterSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $master = $request->user();
        CompanyContext::set(null);

        if (!$master instanceof Master || !$master->tokenCan(MasterAccess::SCOPE)) {
            return response()->json([
                'success' => false,
                'message' => 'This needs a master console session. Sign in through the master console.',
            ], 403);
        }

        if (!$master->is_active) {
            $master->token()?->revoke();

            return response()->json([
                'success' => false,
                'message' => 'Your master account has been deactivated.',
            ], 401);
        }

        return $next($request);
    }
}
