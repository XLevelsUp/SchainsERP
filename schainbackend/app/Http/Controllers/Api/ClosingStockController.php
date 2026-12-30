<?php

namespace App\Http\Controllers\Api;

use App\Support\CompanyDb;
use App\Http\Controllers\Controller;
use App\Services\ClosingStockReportService;
use App\Services\SystemLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Closing Stock (2026-12-02), a company group page: the report for one day,
 * plus its two settings: the Per Gram Price (today's gold rate, one value)
 * and Item Settings (the % each item counts at in the Head Wise Report).
 *
 * The app routes are for heads only (head.only) with an admin's special
 * password on every request (company.password); the console's are
 * AdminReportController's, with the admin's own (special.password). Both
 * use the static respond methods here. A settings change answers with the
 * refreshed report for the date, so the page needs no second password.
 *
 * Save Page and Add Initial Stock wait for their rules (2026-12-02).
 */
class ClosingStockController extends Controller
{
    public function index(Request $request, ClosingStockReportService $reports): JsonResponse
    {
        return self::respond($request, $reports);
    }

    public function updatePerGramPrice(Request $request, ClosingStockReportService $reports): JsonResponse
    {
        return self::respondPerGramPrice($request, $reports, (int) auth()->id(), null);
    }

    public function updateItemSettings(Request $request, ClosingStockReportService $reports): JsonResponse
    {
        return self::respondItemSettings($request, $reports, (int) auth()->id(), null);
    }

    public static function respond(Request $request, ClosingStockReportService $reports): JsonResponse
    {
        $validator = Validator::make($request->all(), self::dateRules());
        if ($validator->fails()) {
            return self::invalid($validator->errors()->toArray());
        }

        return self::report($request, $reports, 'Closing stock fetched successfully.');
    }

    /** The Per Gram Price: more than 0, up to 2 decimals. The console's audit log records it; the app's goes to system_logs. */
    public static function respondPerGramPrice(Request $request, ClosingStockReportService $reports, ?int $userId, ?int $adminId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            ...self::dateRules(),
            'per_gram_price' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
        ], [
            'per_gram_price.regex' => 'The per gram price may have at most 2 decimals.',
        ]);
        if ($validator->fails()) {
            return self::invalid($validator->errors()->toArray());
        }

        $previous = $reports->perGramPrice();
        $value = number_format((float) $request->input('per_gram_price'), 2, '.', '');

        try {
            $key = ClosingStockReportService::PER_GRAM_PRICE_KEY;
            $row = ['setting_value' => json_encode($value), 'updated_at' => now()];
            if (CompanyDb::table('system_settings')->where('setting_key', $key)->exists()) {
                CompanyDb::table('system_settings')->where('setting_key', $key)->update($row);
            } else {
                CompanyDb::table('system_settings')->insert($row + [
                    ...CompanyDb::owner(),
                    'setting_key' => $key,
                    'description' => "Closing Stock's Per Gram Price (today's gold rate)",
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('ClosingStockController per gram price failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to save the per gram price.'], 500);
        }

        if ($adminId === null) {
            SystemLogService::log(
                'COMPANY', 'CLOSING_STOCK_RATE_UPDATE', $userId, null, 'system_settings',
                "Per Gram Price changed from " . ($previous ?? 'not set') . " to {$value}",
                ['per_gram_price' => $value], ['previous' => $previous],
            );
        }

        return self::report($request, $reports, 'Per gram price saved.');
    }

    /** Item Settings: a % (0 to 100, up to 3 decimals) per item, or empty to unset it (0%). */
    public static function respondItemSettings(Request $request, ClosingStockReportService $reports, ?int $userId, ?int $adminId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            ...self::dateRules(),
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'distinct', 'exists:items,item_id'],
            'items.*.touch' => ['nullable', 'numeric', 'min:0', 'max:100', 'regex:/^\d+(\.\d{1,3})?$/'],
        ], [
            'items.*.touch.regex' => 'Each item may have at most 3 decimals.',
        ]);
        if ($validator->fails()) {
            return self::invalid($validator->errors()->toArray());
        }

        $changes = [];
        try {
            DB::transaction(function () use ($request, &$changes) {
                foreach ($request->input('items') as $entry) {
                    $touch = ($entry['touch'] ?? null) === null || $entry['touch'] === ''
                        ? null
                        : number_format((float) $entry['touch'], 3, '.', '');
                    $before = CompanyDb::table('items')->where('item_id', $entry['item_id'])->value('closing_stock_touch');
                    $beforeText = $before === null ? null : number_format((float) $before, 3, '.', '');
                    if ($beforeText === $touch) {
                        continue;
                    }
                    CompanyDb::table('items')->where('item_id', $entry['item_id'])->update(['closing_stock_touch' => $touch]);
                    $changes[] = ['item_id' => (int) $entry['item_id'], 'from' => $beforeText, 'to' => $touch];
                }
            });
        } catch (\Throwable $e) {
            Log::error('ClosingStockController item settings failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to save the item settings.'], 500);
        }

        if ($adminId === null && $changes !== []) {
            SystemLogService::log(
                'COMPANY', 'CLOSING_STOCK_ITEM_SETTINGS', $userId, null, 'items',
                'Closing Stock item settings changed for ' . count($changes) . ' item(s)',
                ['items' => $changes],
            );
        }

        return self::report($request, $reports, 'Item settings saved.');
    }

    private static function dateRules(): array
    {
        return ['date' => ['nullable', 'date_format:Y-m-d']];
    }

    private static function report(Request $request, ClosingStockReportService $reports, string $message): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $reports->report($request->input('date') ?: now()->toDateString()),
            ], 200);
        } catch (\Throwable $e) {
            Log::error('ClosingStockController failed', ['path' => $request->path(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to compile the closing stock.'], 500);
        }
    }

    private static function invalid(array $errors): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Validation error', 'errors' => $errors], 422);
    }
}
