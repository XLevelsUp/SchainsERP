<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WastageReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * The Wastage Report and the Gold Wastage Report (2026-12-03): the stock
 * entries carrying wastage over a date range, OUT / IN / TOTAL. The app
 * routes are for heads only (head.only), since they list every entry; the
 * console's are AdminReportController::wastage / goldWastage. Both use
 * respond(). Filters: item_id (one of the report's items), from_date (today
 * when empty), to_date (from_date when empty), inclusive.
 */
class WastageReportController extends Controller
{
    public function wastage(Request $request, WastageReportService $reports): JsonResponse
    {
        return self::respond($request, $reports, 'fitem');
    }

    public function goldWastage(Request $request, WastageReportService $reports): JsonResponse
    {
        return self::respond($request, $reports, 'gold');
    }

    public static function respond(Request $request, WastageReportService $reports, string $kind): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'nullable|integer|exists:items,item_id',
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
        ]);
        $validator->after(function ($v) use ($request, $reports, $kind) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if ($request->filled('item_id') && ! $reports->itemBelongs($kind, $request->integer('item_id'))) {
                $v->errors()->add('item_id', $kind === 'fitem'
                    ? 'Pick a FITEM item; the other items are on the Gold Wastage Report.'
                    : 'FITEM items are on the Wastage Report.');
            }
            $from = $request->input('from_date') ?: date('Y-m-d');
            if ($request->filled('to_date') && $request->input('to_date') < $from) {
                $v->errors()->add('to_date', 'The To Date must be on or after the From Date.');
            }
        });
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        $from = $request->input('from_date') ?: date('Y-m-d');
        $to = $request->input('to_date') ?: $from;

        try {
            return response()->json([
                'success' => true,
                'message' => $kind === 'fitem' ? 'Wastage report fetched successfully.' : 'Gold wastage report fetched successfully.',
                'data' => $reports->report($kind, $request->filled('item_id') ? $request->integer('item_id') : null, $from, $to),
            ], 200);
        } catch (\Throwable $e) {
            Log::error('WastageReportController failed', ['path' => $request->path(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile the report.'], 500);
        }
    }
}
