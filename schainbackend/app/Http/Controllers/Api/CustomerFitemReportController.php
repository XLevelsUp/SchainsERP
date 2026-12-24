<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CustomerFitemReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * The company group's Customer FITEM page (2026-12-10). The app route is for
 * heads only, with an admin's special password on every load; the console's
 * (AdminReportController::customerFitem) needs the admin's own. Both use
 * respond().
 *
 * Filters: item_ids[] (FITEM items; none = all), user_ids[] (any of the listed people),
 * from_date (empty = from the first entry), to_date (empty = today);
 * inclusive.
 */
class CustomerFitemReportController extends Controller
{
    /** "From the first entry": earlier than any stock entry. */
    private const FROM_THE_START = '2000-01-01';

    /** The app: only the signed-in head's own entries (agreed 2026-12-23). */
    public function index(Request $request, CustomerFitemReportService $reports): JsonResponse
    {
        return self::respond($request, $reports, (int) $request->user()->user_id);
    }

    /** $headId: the app's signed-in head; null in the console (every head's entries). */
    public static function respond(Request $request, CustomerFitemReportService $reports, ?int $headId = null): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'item_ids' => 'nullable|array|max:500',
            'item_ids.*' => 'integer|distinct|exists:items,item_id',
            'user_ids' => 'nullable|array|max:500',
            'user_ids.*' => 'integer|distinct',
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
        ]);
        $validator->after(function ($v) use ($request, $reports) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            foreach ((array) $request->input('item_ids', []) as $itemId) {
                if (! $reports->isFitemItem((int) $itemId)) {
                    $v->errors()->add('item_ids', 'Pick FITEM items only.');
                    break;
                }
            }
            if ($request->filled('from_date') && $request->input('to_date', date('Y-m-d')) < $request->input('from_date')) {
                $v->errors()->add('to_date', 'The Date must be on or after the From Date.');
            }
        });
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        $to = $request->input('to_date') ?: date('Y-m-d');
        $from = $request->input('from_date') ?: self::FROM_THE_START;

        try {
            $data = $reports->report(
                (array) $request->input('item_ids', []),
                (array) $request->input('user_ids', []),
                $from,
                $to,
                $headId,
            );
            // Say "from the start" as the request did: an empty From Date.
            $data['from_date'] = $request->input('from_date') ?: null;

            return response()->json(['success' => true, 'message' => 'Customer FITEM report fetched successfully.', 'data' => $data], 200);
        } catch (\Throwable $e) {
            Log::error('CustomerFitemReportController failed', ['path' => $request->path(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile the report.'], 500);
        }
    }
}
