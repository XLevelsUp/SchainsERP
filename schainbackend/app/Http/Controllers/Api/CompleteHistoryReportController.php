<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CompleteHistoryReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * The Completed History Report (2026-12-02), a company group page: every
 * user's complete_history, filtered by User / From Date / To Date. The app
 * route is for heads only with an admin's special password on every load;
 * the console's (AdminReportController::completeHistory) needs the admin's
 * own. Both use respond().
 */
class CompleteHistoryReportController extends Controller
{
    public function index(Request $request, CompleteHistoryReportService $reports): JsonResponse
    {
        return self::respond($request, $reports);
    }

    public static function respond(Request $request, CompleteHistoryReportService $reports): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'nullable|integer|exists:user_details,user_id',
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d|after_or_equal:from_date',
        ], [
            'to_date.after_or_equal' => 'To Date must be on or after From Date.',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        try {
            return response()->json([
                'success' => true,
                'message' => 'Completed history fetched successfully.',
                'data' => $reports->report($request->only(['user_id', 'from_date', 'to_date'])),
            ], 200);
        } catch (\Throwable $e) {
            Log::error('CompleteHistoryReportController failed', ['path' => $request->path(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile the report.'], 500);
        }
    }
}
