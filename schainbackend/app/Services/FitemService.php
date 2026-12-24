<?php

namespace App\Services;

/**
 * The Stocks page's Fitem pop-ups (the legacy "Create new Fitem Entry",
 * 2026-12-24). Both are real stock movements:
 *
 *  - OUT: StockOutService::createStockOut with type FITEM (stock_details):
 *    moves both parties' balances, keeps the bill and OB/CB, refuses grams
 *    the head doesn't hold, and writes the fitem_histories row.
 *  - IN: StockInService::createStockIn with type FITEM (stock_in_details,
 *    where every Stock In entry is): the same, the other way, with no
 *    availability check; its fitem_histories row links fitem_stock_in_id.
 *
 * Until 2026-12-24 both only wrote the rows and moved no balance.
 */
class FitemService
{
    public function __construct(
        private StockOutService $stockOut,
        private StockInService $stockIn,
    ) {
    }

    public function processFitems(array $data, int $actingUserId): array
    {
        return $data['type'] === 'OUT'
            ? $this->stockOut->createStockOut($data, $actingUserId, 'FITEM')
            : $this->stockIn->createStockIn($data, $actingUserId, 'FITEM');
    }
}
