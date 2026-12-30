<?php

namespace App\Http\Controllers\Api;

use App\Support\CompanyDb;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The two lists behind the Stocks page's NEW OUT row (agreed 2026-12-24,
 * the legacy screen): the Waste dropdown (wastage_details, which fills the
 * row's waste %) and the Description dropdown (item_descriptions, which
 * fills its item remarks). Read only: nothing manages them yet.
 */
class StockLookupController extends Controller
{
    public function wastageTypes(): JsonResponse
    {
        $rows = CompanyDb::table('wastage_details')
            ->orderBy('waste_id')
            ->get()
            ->map(fn ($row) => [
                'waste_id' => (int) $row->waste_id,
                'waste_name' => $row->waste_name,
                // A percentage, as typed on the legacy screen ("1.200").
                'waste_value' => is_numeric($row->waste_value) ? (float) $row->waste_value : 0.0,
            ])
            ->values();

        return response()->json(['success' => true, 'message' => 'Wastage types', 'data' => $rows]);
    }

    public function itemDescriptions(): JsonResponse
    {
        $rows = CompanyDb::table('item_descriptions')
            ->where('is_active', true)
            ->orderBy('description')
            ->get(['id', 'description'])
            ->map(fn ($row) => ['id' => (int) $row->id, 'description' => $row->description])
            ->values();

        return response()->json(['success' => true, 'message' => 'Item descriptions', 'data' => $rows]);
    }
}
