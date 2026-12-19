<?php

namespace App\Http\Middleware;

use App\Support\CashActions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * App: refuses a cash action the other party's role doesn't allow (agreed
 * 2026-12-19, App\Support\CashActions). Used as
 * `cash.action:<ACTION>,<field holding that party's user id>`, e.g.
 * `cash.action:PURCHASE_GOLD,customer_id`. Alternative names for the same
 * field are separated by "|" (`recipient_id|given_to`): the first one sent is
 * checked, as the endpoint's request reads them.
 *
 * Runs before validation: a missing or non-numeric id is left to the
 * endpoint's own rules. The refusal is a 422 with the field's error, like any
 * other validation failure.
 */
class EnsureCashActionAllowed
{
    public function handle(Request $request, Closure $next, string $action, string $fields): Response
    {
        foreach (explode('|', $fields) as $field) {
            $userId = $request->input($field);
            if ($userId === null || $userId === '') {
                continue;
            }

            if (is_numeric($userId) && ($message = CashActions::refusal((int) $userId, $action))) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'errors' => [$field => [$message]],
                ], 422);
            }
            break;
        }

        return $next($request);
    }
}
