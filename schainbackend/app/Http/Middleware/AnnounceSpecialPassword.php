<?php

namespace App\Http\Middleware;

use App\Support\SpecialPassword;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the frontend, on every API response, whether the special password is
 * asked for (App\Support\SpecialPassword), so the switch lives in .env only.
 */
class AnnounceSpecialPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set(SpecialPassword::REQUIRED_HEADER, SpecialPassword::enabled() ? '1' : '0');

        return $response;
    }
}
