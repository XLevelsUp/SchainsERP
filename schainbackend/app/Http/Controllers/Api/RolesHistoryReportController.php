<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RolesHistoryReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Roles History (2026-12-01): every active user's gold balance, OUT / IN /
 * TOTAL, optionally for one role; in the app only the head's mapped users
 * (2026-12-23). The app route is for heads only (head.only),
 * because it lists everyone's balances (BalanceVisibility); the console's
 * is AdminReportController::rolesHistory. Both use this respond(). The
 * Customers and Employees pages (2026-12-02) are the same sheet for the
 * CUSTOMER and EMPLOYEE roles, and Retailers the PURCHASE role.
 */
class RolesHistoryReportController extends Controller
{
    /** The app: only the signed-in head's mapped, active users (the legacy screen, 2026-12-23). */
    public function index(Request $request, RolesHistoryReportService $reports): JsonResponse
    {
        return self::respond($request, $reports, (int) $request->user()->user_id);
    }

    /** The company group's Customers page (2026-12-02): the head's mapped customers (2026-12-23), with order totals. */
    public function customers(Request $request, RolesHistoryReportService $reports): JsonResponse
    {
        return self::respondCustomers($request, $reports, (int) $request->user()->user_id);
    }

    /** The company group's Employees page (2026-12-02): the head's mapped employees (2026-12-23). */
    public function employees(Request $request, RolesHistoryReportService $reports): JsonResponse
    {
        return self::respondEmployees($request, $reports, (int) $request->user()->user_id);
    }

    /** The company group's Retailers page (2026-12-02): the PURCHASE role, with phone and cash. */
    public function retailers(Request $request, RolesHistoryReportService $reports): JsonResponse
    {
        return self::respondRetailers($request, $reports);
    }

    public static function respondRetailers(Request $request, RolesHistoryReportService $reports): JsonResponse
    {
        return self::sheet($request, 'Retailers fetched successfully.', fn () => $reports->retailers());
    }

    /** $headId: the app's signed-in head; null in the console (every customer). */
    public static function respondCustomers(Request $request, RolesHistoryReportService $reports, ?int $headId = null): JsonResponse
    {
        return self::sheet($request, 'Customers fetched successfully.', fn () => $reports->customers($headId));
    }

    /** $headId: the app's signed-in head; null in the console (every employee). */
    public static function respondEmployees(Request $request, RolesHistoryReportService $reports, ?int $headId = null): JsonResponse
    {
        return self::sheet($request, 'Employees fetched successfully.', fn () => $reports->employees($headId));
    }

    private static function sheet(Request $request, string $message, callable $run): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'message' => $message, 'data' => $run()], 200);
        } catch (\Throwable $e) {
            Log::error('RolesHistoryReportController failed', ['path' => $request->path(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile the report.'], 500);
        }
    }

    /** $headId: the app's signed-in head; null in the console (every active user). */
    public static function respond(Request $request, RolesHistoryReportService $reports, ?int $headId = null): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'nullable|integer|exists:roles,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        try {
            return response()->json([
                'success' => true,
                'message' => 'Roles history fetched successfully.',
                'data' => $reports->report($request->filled('role_id') ? $request->integer('role_id') : null, $headId),
            ], 200);
        } catch (\Throwable $e) {
            Log::error('RolesHistoryReportController failed', ['path' => $request->path(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile the report.'], 500);
        }
    }
}
