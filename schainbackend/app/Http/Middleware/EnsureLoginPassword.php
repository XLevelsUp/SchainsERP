<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deleting in the app asks the signed-in user for their own login password
 * again (agreed 2026-12-08). The console's deletes use the admin's special
 * password instead (RequireSpecialPassword).
 *
 * The password comes in the body as `current_password`, not in a header: a
 * login password may hold spaces or non-Latin characters, which a header
 * would change. Laravel leaves `current_password` untrimmed.
 *
 * A missing or wrong password is a 422 on `current_password`. Five wrong
 * tries lock the check for that user for five minutes (429).
 */
class EnsureLoginPassword
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $key = ($user instanceof \App\Models\Master ? 'login-password:master:' : 'login-password:user:') . $user->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'success' => false,
                'message' => "Too many incorrect password attempts. Try again in {$seconds} seconds.",
            ], 429, ['Retry-After' => $seconds]);
        }

        $given = $request->input('current_password');

        if (!is_string($given) || $given === '') {
            return $this->invalid('This needs your login password.', $request->isMethod('DELETE') ? 'Enter your login password to delete.' : 'Enter your login password.');
        }

        if (!Hash::check($given, (string) $user->getAuthPassword())) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            return $this->invalid('The password is incorrect.', 'The password is incorrect.');
        }

        RateLimiter::clear($key);

        return $next($request);
    }

    private function invalid(string $message, string $fieldMessage): Response
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => ['current_password' => [$fieldMessage]],
        ], 422);
    }
}
