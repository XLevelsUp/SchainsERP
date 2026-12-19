<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\CashActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin console: which Cash Management actions a role's users can take
 * (agreed 2026-12-19, App\Support\CashActions). The app shows only those
 * buttons for a picked user of the role, and the save endpoints refuse the
 * rest (EnsureCashActionAllowed).
 *
 * No special password (agreed); audited as ROLE_CASH_ACTIONS_CHANGE
 * (LogAdminAction). An empty list is allowed: no buttons.
 */
class RoleCashActionsController extends Controller
{
    // PUT|PATCH: /api/v1/admin/roles/{role}/cash-actions
    public function update(Request $request, int $role): JsonResponse
    {
        $validated = $request->validate([
            'cash_actions' => 'present|array',
            'cash_actions.*' => ['string', 'distinct', Rule::in(CashActions::ALL)],
        ], [
            'cash_actions.*.in' => 'Unknown Cash Management action.',
        ]);

        $model = Role::find($role);

        if (!$model) {
            return response()->json([
                'success' => false,
                'message' => 'Role not found',
            ], 404);
        }

        // Stored in button order, whatever order they came in.
        $model->update([
            'cash_actions' => array_values(array_intersect(CashActions::ALL, $validated['cash_actions'])),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Cash Management buttons for {$model->role} saved.",
            'data' => $model->fresh(),
        ], 200);
    }
}
