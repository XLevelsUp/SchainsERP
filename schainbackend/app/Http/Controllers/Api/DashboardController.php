<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ScopesRecordAccess;
use App\Http\Controllers\Controller;
use App\Models\UserDetail;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The app's Dashboard (agreed 2026-12-16): the signed-in user's own balance
 * and today's One Day Action totals, and the latest actions (a head's:
 * everyone's; anyone else's: their own). Open to every signed-in user.
 */
class DashboardController extends Controller
{
    use ScopesRecordAccess;

    public function show(Request $request, DashboardService $dashboard): JsonResponse
    {
        try {
            $user = UserDetail::with('role')->findOrFail($this->actingUserId($request));

            return response()->json([
                'success' => true,
                'message' => 'Dashboard loaded.',
                'data' => $dashboard->forUser($user),
            ]);
        } catch (\Throwable $e) {
            Log::error('DashboardController::show failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to load the dashboard.'], 500);
        }
    }
}
