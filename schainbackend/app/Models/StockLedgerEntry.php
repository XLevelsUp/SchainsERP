<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Support\CompanyDb;
use LogicException;

/**
 * Every stock entry, from both stock tables, for the listings (agreed
 * 2026-12-10): Transaction History, One Day Action, Items OB CB,
 * Consolidated and ID Wise.
 *
 * Stock In, GMS In and Numeric Wastage In are saved in `stock_in_details`;
 * everything else in `stock_details`. The two tables share their columns, so
 * this model reads a UNION ALL of both, aliased `stock_details` so the
 * reports' existing filters and raw SQL keep working unchanged.
 *
 * - `source` says where a row lives: 'stock' (stock_details) or 'stock_in'
 *   (stock_in_details). The ids are numbered separately, so `stock_id`
 *   alone is not unique here: the pair (source, stock_id) is.
 * - The `to_*` columns exist only on stock_details; they read NULL for
 *   stock_in rows.
 * - Read only: writes still go through StockDetails / StockInDetail.
 *
 * The lot pickers (getAvailableMetals, getAvailableStockLots) keep reading
 * stock_details only: that is the legacy query (agreed 2026-12-10).
 */
class StockLedgerEntry extends StockDetails
{
    public const SOURCE_STOCK = 'stock';
    public const SOURCE_STOCK_IN = 'stock_in';

    /** Columns both tables have, in one fixed order for the UNION. */
    private const SHARED_COLUMNS = [
        'company_id', 'item_id', 'given_by', 'given_to', 'type', 'entry_type', 'stock_type',
        'grams', 'no_of_pcs', 'touch', 'purity', 'remarks', 'waste_total', 'waste_value',
        'mtouch', 'gms_mtouch', 'gms_mthouch_wastage', 'waste_id', 'bill_id', 'balance',
        'stock_in_id', 'is_freezed', 'is_completed', 'is_receiver_completed', 'is_hided',
        'added_by', 'to_item_id',
        'given_by_item_grams_op', 'given_to_item_grams_op', 'given_by_item_purity_op', 'given_to_item_purity_op',
        'given_by_item_grams_cb', 'given_to_item_grams_cb', 'given_by_item_purity_cb', 'given_to_item_purity_cb',
        'item_remarks', 'stock_in_ob', 'stock_in_cb', 'stock_in_ob_purity', 'stock_in_cb_purity',
        'retailer_id', 'retailer_op_grams', 'retailer_op_purity',
        'to_retailer_id', 'to_retailer_op_grams', 'to_retailer_op_purity',
        'reply_history_json', 'obcb_details',
        'reversal_of_id', 'corrects_id', 'corrected_by_id',
        'added_at', 'created_at', 'updated_at',
    ];

    /** stock_details-only columns => the SQL type their NULL takes on stock_in rows. */
    private const STOCK_ONLY_COLUMNS = [
        'to_touch' => 'numeric',
        'to_purity' => 'numeric',
        'to_waste_value' => 'numeric',
        'to_waste_id' => 'integer',
        'to_waste_total' => 'numeric',
        'to_mtouch' => 'numeric',
    ];

    public function newModelQuery()
    {
        return parent::newModelQuery()->fromSub(self::unionQuery(), $this->getTable());
    }

    public static function unionQuery(): \Illuminate\Database\Query\Builder
    {
        $shared = implode(', ', self::SHARED_COLUMNS);
        $stockOnly = implode(', ', array_keys(self::STOCK_ONLY_COLUMNS));
        $nulls = implode(', ', array_map(
            fn (string $column, string $type) => "CAST(NULL AS {$type}) AS {$column}",
            array_keys(self::STOCK_ONLY_COLUMNS),
            self::STOCK_ONLY_COLUMNS,
        ));

        $stockIn = CompanyDb::table('stock_in_details')->selectRaw(
            "stock_in_detail_id AS stock_id, '" . self::SOURCE_STOCK_IN . "' AS source, {$shared}, {$nulls}"
        );

        return CompanyDb::table('stock_details')
            ->selectRaw("stock_id, '" . self::SOURCE_STOCK . "' AS source, {$shared}, {$stockOnly}")
            ->unionAll($stockIn);
    }

    /** Newest first across both tables (the ids are numbered separately). */
    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('added_at')->orderByDesc('source')->orderByDesc('stock_id');
    }

    public function save(array $options = [])
    {
        throw new LogicException('StockLedgerEntry is read only; write StockDetails or StockInDetail.');
    }

    public function delete()
    {
        throw new LogicException('StockLedgerEntry is read only; write StockDetails or StockInDetail.');
    }
}
