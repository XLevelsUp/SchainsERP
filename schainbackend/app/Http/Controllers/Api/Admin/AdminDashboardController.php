<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * The console's Dashboard (agreed 2026-12-16): every head's balance, today
 * across all heads, users by role and everyone's latest actions. Every load
 * needs the special password (`special.password` on the route), like the
 * company pages.
 */
class AdminDashboardController extends Controller
{
    public function show(DashboardService $dashboard): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'message' => 'Dashboard loaded.',
                'data' => $dashboard->forConsole(),
            ]);
        } catch (\Throwable $e) {
            Log::error('AdminDashboardController::show failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to load the dashboard.'], 500);
        }
    }
}
