<?php

namespace App\Http\Middleware;

use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the request's company from the signed-in account (2026-12-30). Runs
 * right after the token check, before anything reads the database.
 *
 * Switching a company off in the master console ends its users' and its
 * admin's sessions on their next request.
 */
class EnsureCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        CompanyContext::set(null);

        if ($account?->company_id === null) {
            return response()->json([
                'success' => false,
                'message' => 'This account is not linked to a company. Please contact your administrator.',
            ], 403);
        }

        if (!$account->hasActiveCompany()) {
            $account->token()?->revoke();

            return response()->json([
                'success' => false,
                'message' => 'Your company has been deactivated. Please contact support.',
            ], 401);
        }

        CompanyContext::set((int) $account->company_id);

        return $next($request);
    }
}
