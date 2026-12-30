<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Support\AdminAccess;
use App\Support\AdminPasswordPolicy;
use App\Support\SpecialPassword;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The company group's pages in the app (agreed 2026-12-02): every load needs
 * an admin's special password, sent in the X-Special-Password header, the
 * same header the console uses (RequireSpecialPassword).
 *
 * App users have no special password of their own (it belongs to admin
 * accounts), so the password is accepted when it is the special password of
 * their own company's active admin (2026-12-30).
 *
 * A missing or wrong password is a 422 on `special_password`. Five wrong
 * tries lock the check for that app user for five minutes (429).
 */
class EnsureCompanyPassword
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        // Switched off for development (SPECIAL_PASSWORD_ENABLED=false).
        if (!SpecialPassword::enabled()) {
            return $next($request);
        }

        $key = 'company-password:user:' . $request->user()->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'success' => false,
                'message' => "Too many incorrect special password attempts. Try again in {$seconds} seconds.",
            ], 429, ['Retry-After' => $seconds]);
        }

        $given = (string) $request->header(AdminAccess::SPECIAL_PASSWORD_HEADER, '');

        if ($given === '') {
            return $this->invalid('This page needs the special password.', 'Enter the special password to open this page.');
        }

        $matches = Admin::where('company_id', \App\Support\CompanyContext::id())
            ->where('is_active', true)
            ->get(['id', 'special_password_hash'])
            ->contains(fn (Admin $admin) => AdminPasswordPolicy::checkSpecialPassword($admin, $given));

        if (!$matches) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            return $this->invalid('The special password is incorrect.', 'The special password is incorrect.');
        }

        RateLimiter::clear($key);

        return $next($request);
    }

    private function invalid(string $message, string $fieldMessage): Response
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => ['special_password' => [$fieldMessage]],
        ], 422);
    }
}
