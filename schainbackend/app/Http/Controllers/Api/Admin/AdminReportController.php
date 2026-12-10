<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\RolesHistoryReportController;
use App\Http\Controllers\Controller;
use App\Services\RolesHistoryReportService;
use App\Models\StockDetails;
use App\Rules\HeadUser;
use App\Services\ItemHistoryReportService;
use App\Services\ReportService;
use App\Support\ItemHistoryFilters;
use App\Support\OneDayActionFilters;
use App\Support\ReportCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The stock reports in the admin console (agreed 2026-11-24): the same
 * ReportService logic the heads' app screens use, for every head.
 *
 *  - Items OB & CB and Consolidated are running balances from one head's
 *    side, so they're run per head (head_id required, a HEAD user); the
 *    console shows one section per head ("grouped by head").
 *  - One Day Action covers every head when head_id is left out.
 *  - ID Wise looks up any stock ID, whichever head it belongs to.
 *
 * Read-only; nothing here changes a balance.
 */
class AdminReportController extends Controller
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    public function itemsObcb(Request $request): JsonResponse
    {
        return $this->respond($request, true, 'Items OB & CB report compiled successfully.',
            fn (int $headId) => $this->reports->getItemsObcbReport($request->all(), $headId));
    }

    public function exportItemsObcb(Request $request): Response
    {
        return $this->export($request, fn (int $headId) => ReportCsv::itemsObcb(
            $this->reports->getItemsObcbReport(['is_export' => true] + $request->all(), $headId),
            "history_items_obcb_head_{$headId}.csv",
            $request->string('columns')->toString(),
        ));
    }

    public function consolidated(Request $request): JsonResponse
    {
        return $this->respond($request, true, 'Consolidated report retrieved successfully.',
            fn (int $headId) => $this->reports->getConsolidatedReport($request->all(), $headId));
    }

    public function exportConsolidated(Request $request): Response
    {
        return $this->export($request, fn (int $headId) => ReportCsv::consolidated(
            $this->reports->getConsolidatedReport(['is_export' => true] + $request->all(), $headId),
            "consolidated_report_head_{$headId}.csv",
            $request->string('columns')->toString(),
        ));
    }

    /**
     * All heads unless head_id narrows it to one. Stock and cash sections,
     * defaulting to today, like the app.
     */
    public function oneDayAction(Request $request): JsonResponse
    {
        if ($invalid = OneDayActionFilters::invalid($request)) {
            return $invalid;
        }

        return $this->respond($request, false, 'One day action report fetched successfully.',
            fn (?int $headId) => $this->reports->getOneDayActionReport(OneDayActionFilters::from($request), $headId));
    }

    /**
     * Item Change History (2026-11-25): every user's changes, or one head's
     * (its own and its mapped employees') when head_id is given.
     */
    public function itemChanges(Request $request, ItemHistoryReportService $history): JsonResponse
    {
        if ($invalid = ItemHistoryFilters::invalid($request)) {
            return $invalid;
        }

        return $this->respond($request, false, 'Item change history fetched successfully.',
            fn (?int $headId) => $history->itemChanges(
                ItemHistoryFilters::from($request), $headId === null ? null : $history->scopeFor($headId)));
    }

    /** Item Conversion Group History (2026-11-25), grouped by item pair; scope as itemChanges. */
    public function itemConversionGroups(Request $request, ItemHistoryReportService $history): JsonResponse
    {
        if ($invalid = ItemHistoryFilters::invalid($request)) {
            return $invalid;
        }

        return $this->respond($request, false, 'Item conversion group history fetched successfully.',
            fn (?int $headId) => $history->conversionGroups(
                ItemHistoryFilters::from($request), $headId === null ? null : $history->scopeFor($headId)));
    }

    /** Roles History (2026-12-01): every user's balance, OUT / IN / TOTAL, optionally one role. */
    public function rolesHistory(Request $request, RolesHistoryReportService $rolesHistory): JsonResponse
    {
        return RolesHistoryReportController::respond($request, $rolesHistory);
    }

    /** The company group's Customers page (2026-12-02): the CUSTOMER role, with order totals. */
    public function customers(Request $request, RolesHistoryReportService $rolesHistory): JsonResponse
    {
        return RolesHistoryReportController::respondCustomers($request, $rolesHistory);
    }

    /** The company group's Employees page (2026-12-02): the EMPLOYEE role. */
    public function employees(Request $request, RolesHistoryReportService $rolesHistory): JsonResponse
    {
        return RolesHistoryReportController::respondEmployees($request, $rolesHistory);
    }

    /** The Wastage Report (2026-12-03): every FITEM entry with wastage. */
    public function wastage(Request $request, \App\Services\WastageReportService $reports): JsonResponse
    {
        return \App\Http\Controllers\Api\WastageReportController::respond($request, $reports, 'fitem');
    }

    /** The Gold Wastage Report (2026-12-03): every other item's entries with wastage. */
    public function goldWastage(Request $request, \App\Services\WastageReportService $reports): JsonResponse
    {
        return \App\Http\Controllers\Api\WastageReportController::respond($request, $reports, 'gold');
    }

    /** The company group's Retailers page (2026-12-02): the PURCHASE role. */
    public function retailers(Request $request, RolesHistoryReportService $rolesHistory): JsonResponse
    {
        return RolesHistoryReportController::respondRetailers($request, $rolesHistory);
    }

    /** The Completed History Report (2026-12-02): every user's, with the User / date filters. */
    public function completeHistory(Request $request, \App\Services\CompleteHistoryReportService $reports): JsonResponse
    {
        return \App\Http\Controllers\Api\CompleteHistoryReportController::respond($request, $reports);
    }

    /** Customer FITEM (2026-12-10): every listed person's FITEM Out and In. */
    public function customerFitem(Request $request, \App\Services\CustomerFitemReportService $reports): JsonResponse
    {
        return \App\Http\Controllers\Api\CustomerFitemReportController::respond($request, $reports);
    }

    /** Closing Stock (2026-12-02): the day's report. */
    public function closingStock(Request $request, \App\Services\ClosingStockReportService $reports): JsonResponse
    {
        return \App\Http\Controllers\Api\ClosingStockController::respond($request, $reports);
    }

    /** Closing Stock's Per Gram Price; the audit log (LogAdminAction) records it. */
    public function closingStockPerGramPrice(Request $request, \App\Services\ClosingStockReportService $reports): JsonResponse
    {
        return \App\Http\Controllers\Api\ClosingStockController::respondPerGramPrice($request, $reports, null, (int) $request->user()->id);
    }

    /** Closing Stock's Item Settings; the audit log (LogAdminAction) records it. */
    public function closingStockItemSettings(Request $request, \App\Services\ClosingStockReportService $reports): JsonResponse
    {
        return \App\Http\Controllers\Api\ClosingStockController::respondItemSettings($request, $reports, null, (int) $request->user()->id);
    }

    public function idWise(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['stock_id' => 'required|integer', 'source' => 'nullable|in:stock,stock_in']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        // source=stock_in: a Stock In / GMS In / Numeric Wastage In entry (2026-12-10).
        $source = $request->input('source') ?: \App\Models\StockLedgerEntry::SOURCE_STOCK;
        $stock = $source === \App\Models\StockLedgerEntry::SOURCE_STOCK_IN
            ? \App\Models\StockInDetail::find($request->integer('stock_id'))
            : StockDetails::find($request->integer('stock_id'));
        if (!$stock) {
            return response()->json(['success' => false, 'message' => 'Stock ID not found.'], 404);
        }

        try {
            // The service takes a head for its signature only; the lineage is
            // the same whoever looks at it.
            $result = $this->reports->getIdWiseStockReport($request->integer('stock_id'), (int) ($stock->given_by ?: $stock->given_to), $source);

            return response()->json(['success' => true, 'message' => 'ID-Wise stock report compiled successfully.', 'data' => $result], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Stock ID not found.'], 404);
        } catch (\Throwable $e) {
            Log::error('AdminReportController::idWise failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile ID-Wise stock report.'], 500);
        }
    }

    /** Validates head_id (a HEAD user; required or optional), then runs $run. */
    private function respond(Request $request, bool $headRequired, string $message, callable $run): JsonResponse
    {
        try {
            $headId = $this->headId($request, $headRequired);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        }

        try {
            return response()->json(['success' => true, 'message' => $message, 'data' => $run($headId)], 200);
        } catch (\Throwable $e) {
            Log::error('AdminReportController failed', ['route' => $request->route()?->getName(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile the report.'], 500);
        }
    }

    private function export(Request $request, callable $run): Response
    {
        try {
            $headId = $this->headId($request, true);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        }

        try {
            return $run($headId);
        } catch (\Throwable $e) {
            Log::error('AdminReportController export failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Export failed.'], 500);
        }
    }

    private function headId(Request $request, bool $required): ?int
    {
        Validator::make($request->all(), [
            'head_id' => [$required ? 'required' : 'nullable', 'integer', new HeadUser()],
        ], [
            'head_id.required' => 'Pick a head.',
        ])->validate();

        return $request->filled('head_id') ? $request->integer('head_id') : null;
    }
}
