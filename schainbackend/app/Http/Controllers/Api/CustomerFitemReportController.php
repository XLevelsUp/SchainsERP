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
 * Filters: item_id (a FITEM item), user_ids[] (any of the listed people),
 * from_date (empty = from the first entry), to_date (empty = today);
 * inclusive.
 */
class CustomerFitemReportController extends Controller
{
    /** "From the first entry": earlier than any stock entry. */
    private const FROM_THE_START = '2000-01-01';

    public function index(Request $request, CustomerFitemReportService $reports): JsonResponse
    {
        return self::respond($request, $reports);
    }

    public static function respond(Request $request, CustomerFitemReportService $reports): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'nullable|integer|exists:items,item_id',
            'user_ids' => 'nullable|array|max:500',
            'user_ids.*' => 'integer|distinct',
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
        ]);
        $validator->after(function ($v) use ($request, $reports) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if ($request->filled('item_id') && ! $reports->isFitemItem($request->integer('item_id'))) {
                $v->errors()->add('item_id', 'Pick a FITEM item.');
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
                $request->filled('item_id') ? $request->integer('item_id') : null,
                (array) $request->input('user_ids', []),
                $from,
                $to,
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
