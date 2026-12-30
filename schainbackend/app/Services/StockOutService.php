<?php

namespace App\Services;

use App\Support\CompanyDb;
use App\Models\OverAllBill;
use App\Models\BillingEntry;
use App\Models\StockDetails;
use App\Models\StockInDetail;
use App\Models\ItemChangeHistory;
use App\Models\GmsHistory;
use App\Models\NumericWastage;
use App\Models\CashTxnDetail;
use App\Models\GoldConversion;
use App\Models\GoldConversionAlloy;
use App\Models\UserDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Services\SystemLogService;

class StockOutService extends BaseStockService
{
    /**
     * 1. Process normal stock outward transaction (New Out) - supports dynamic arrays
     *
     * $type 'FITEM' is the Stocks page's Fitem OUT pop-up (2026-12-24, the
     * legacy "Create new Fitem Entry"): the same stock out, but each row
     * carries an MTouch, its purity is grams × touch ÷ 100 (no wastage
     * added), its wastage is grams × (touch − MTouch) ÷ 100 (the figure the
     * Wastage Report reads), and a fitem_histories row is kept beside it.
     *
     * Before anything moves, every item must hold the grams asked for
     * ("Stock Not Available", agreed 2026-12-24).
     */
    public function createStockOut(array $data, int $addedBy, string $type = 'NORMAL'): array
    {
        return DB::transaction(function () use ($data, $addedBy, $type) {
            $givenBy = UserDetail::where('user_id', $data['given_by'])->lockForUpdate()->firstOrFail();
            $givenTo = UserDetail::where('user_id', $data['given_to'])->lockForUpdate()->firstOrFail();
            $addedAt = isset($data['added_at']) ? \Illuminate\Support\Carbon::parse($data['added_at']) : now();
            $isFitem = $type === 'FITEM';

            $this->assertItemsAvailable($givenBy->user_id, $this->gramsByItem($data['items'], 'item_id', 'grams'));

            $createdStocks = [];

            // Billing Entry
            $overallBill = OverAllBill::create([
                'is_active' => true,
                'is_cash_updated' => false,
                'created_at' => $addedAt,
                'updated_at' => $addedAt,
            ]);

            $billingEntry = BillingEntry::create([
                'over_all_bill_id' => $overallBill->id,
                'type' => 'OUT',
                'head_id' => $addedBy,
                'user_id' => $givenTo->user_id,
                'ob_purity' => 0,
                'ob_grams' => 0,
                'from_ob_purity' => 0,
                'from_ob_grams' => 0,
                'added_at' => $addedAt,
                'created_at' => $addedAt,
                'updated_at' => $addedAt,
            ]);

            foreach ($data['items'] as $itemData) {
                $itemId = $itemData['item_id'];
                $grams = $itemData['grams'];
                $touch = $itemData['touch'];
                $noOfPcs = $itemData['no_of_pcs'] ?? null;
                $remarks = $itemData['remarks'] ?? null;
                $itemRemarks = $itemData['item_remarks'] ?? null;
                $wasteId = $itemData['waste_id'] ?? null;
                $wasteTotal = $itemData['waste_total'] ?? 0;
                $itemAddedAt = isset($itemData['added_at']) ? \Illuminate\Support\Carbon::parse($itemData['added_at']) : $addedAt;
                $mtouch = null;

                if ($isFitem) {
                    // Legacy Fitem pop-up: wastage = grams × (touch − MTouch) ÷ 100,
                    // total (purity) = grams × touch ÷ 100. Always worked out here.
                    $mtouch = $this->num($itemData['mtouch'] ?? 0);
                    $wasteTotal = 0;
                    $wasteId = null;
                    $wasteValue = $this->div($this->mul($grams, $this->sub($touch, $mtouch)), '100');
                    $purity = $this->div($this->mul($grams, $touch), '100');
                } else {
                    // waste_value = grams * waste_total / 100
                    $wasteValue = $itemData['waste_value'] ?? $itemData['wValue'] ?? $this->div($this->mul($grams, $wasteTotal), '100');

                    // purity = (grams + waste_value) * touch / 100: the legacy
                    // Stocks screen's rule (agreed 2026-12-24). Until then it was
                    // grams * touch / 100 + waste_value.
                    $purity = $itemData['purity'] ?? $this->div($this->mul($this->add($grams, $wasteValue), $touch), '100');
                }

                // calculate grams changes based on roles (head does not add wastage to their balance)
                $givenbygrams = $giventograms = $grams;
                if ($wasteTotal) {
                    if ($this->carriesWastage($givenBy)) {
                        $givenbygrams = $this->add($grams, $wasteValue);
                    }
                    if ($this->carriesWastage($givenTo)) {
                        $giventograms = $this->add($grams, $wasteValue);
                    }
                }

                // Snapshot OB details
                $obSnapshot = [
                    'given_by_details' => [
                        'ob' => $this->buildUserItemDetails($givenBy->user_id, $itemId, null, 'ob'),
                    ],
                    'given_to_details' => [
                        'ob' => $this->buildUserItemDetails($givenTo->user_id, $itemId, null, 'ob'),
                    ]
                ];

                // Create StockDetails row
                $stock = StockDetails::create([
                    'item_id' => $itemId,
                    'given_by' => $givenBy->user_id,
                    'given_to' => $givenTo->user_id,
                    'type' => $isFitem ? 'FITEM' : 'NORMAL',
                    'entry_type' => 'NORMAL',
                    'stock_type' => 'OUT',
                    'grams' => $grams,
                    'no_of_pcs' => $noOfPcs,
                    'touch' => $touch,
                    'mtouch' => $mtouch,
                    'purity' => $purity,
                    'remarks' => $remarks,
                    'item_remarks' => $itemRemarks,
                    'waste_id' => $wasteId,
                    'waste_total' => $wasteTotal,
                    'waste_value' => $wasteValue,
                    'bill_id' => $billingEntry->bill_id, // BillingEntry's key is bill_id (->id was always null, fixed 2026-12-24)
                    'balance' => $grams,
                    'added_by' => $addedBy,
                    'given_by_item_grams_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_to_item_grams_op' => $obSnapshot['given_to_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_by_item_purity_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'given_to_item_purity_op' => $obSnapshot['given_to_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'added_at' => $itemAddedAt,
                    'created_at' => $itemAddedAt,
                    'updated_at' => $itemAddedAt,
                ]);

                // Update user balances: deduct from sender, add to receiver
                $givenBy->grams_grand_total = $this->sub($givenBy->grams_grand_total, $givenbygrams);
                $givenBy->purity_grand_total = $this->sub($givenBy->purity_grand_total, $purity);
                $givenBy->save();

                $this->updateUserItemBalance($givenBy->user_id, $itemId, "-$givenbygrams", "-$purity");

                $givenTo->grams_grand_total = $this->add($givenTo->grams_grand_total, $giventograms);
                $givenTo->purity_grand_total = $this->add($givenTo->purity_grand_total, $purity);
                $givenTo->save();

                $this->updateUserItemBalance($givenTo->user_id, $itemId, $giventograms, $purity);

                // Snapshot CB details
                $cbSnapshot = [
                    'given_by_details' => [
                        'cb' => $this->buildUserItemDetails($givenBy->user_id, $itemId, null, 'cb'),
                    ],
                    'given_to_details' => [
                        'cb' => $this->buildUserItemDetails($givenTo->user_id, $itemId, null, 'cb'),
                    ]
                ];

                $snapshot = array_merge_recursive($obSnapshot, $cbSnapshot);

                // Save CB snapshot directly on model using saveQuietly to prevent observer loops
                $stock->obcb_details = $snapshot;
                $stock->given_by_item_grams_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_grams'] ?? 0;
                $stock->given_to_item_grams_cb = $cbSnapshot['given_to_details']['cb']['item_details']['cb_grams'] ?? 0;
                $stock->given_by_item_purity_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_purity'] ?? 0;
                $stock->given_to_item_purity_cb = $cbSnapshot['given_to_details']['cb']['item_details']['cb_purity'] ?? 0;
                $stock->saveQuietly();

                if ($isFitem) {
                    CompanyDb::table('fitem_histories')->insert([
                        ...CompanyDb::owner(),
                        'grams' => $grams,
                        'touch' => $touch,
                        'purity' => $purity,
                        'mtouch' => $mtouch,
                        'wastage' => $wasteValue,
                        'total' => $purity,
                        'fitem_type' => 'OUT',
                        'fitem_stock_out_id' => $stock->stock_id,
                        'box_id' => $itemData['box_id'] ?? null,
                        'created_at' => $itemAddedAt,
                        'updated_at' => $itemAddedAt,
                    ]);
                }

                $createdStocks[] = $stock;
            }

            Cache::forget("user:{$givenBy->user_id}:balances");
            Cache::forget("user:{$givenTo->user_id}:balances");

            SystemLogService::log(
                'STOCK',
                $isFitem ? 'FITEM_OUT' : 'STOCK_OUT',
                $addedBy,
                count($createdStocks) > 0 ? $createdStocks[0]->stock_id : null,
                'stock_details',
                ($isFitem ? 'Fitem' : 'Stock') . " OUT registered with " . count($createdStocks) . " items from User #{$givenBy->user_id} to User #{$givenTo->user_id}",
                $data,
                ['items_count' => count($createdStocks), 'given_by' => $givenBy->user_id, 'given_to' => $givenTo->user_id]
            );

            return $createdStocks;
        }, 5);
    }

    /**
     * 2. Swaps stock weight from one item category to another (Item Change) - supports dynamic arrays
     *
     * Always on the acting user's own stock (2026-11-13): $addedBy, the
     * logged-in user, is the user whose items change. A lot (stock_in_id)
     * must be one of theirs and of the item being changed.
     */
    public function createItemChange(array $data, int $addedBy): array
    {
        return DB::transaction(function () use ($data, $addedBy) {
            $user = UserDetail::where('user_id', $addedBy)->lockForUpdate()->firstOrFail();
            $addedAt = isset($data['added_at']) ? \Illuminate\Support\Carbon::parse($data['added_at']) : now();

            // "Stock Not Available" (legacy, agreed 2026-12-24).
            $this->assertItemsAvailable($user->user_id, $this->gramsByItem($data['items'], 'from_item_id', 'grams'));

            $createdHistories = [];

            foreach ($data['items'] as $itemData) {
                $stockInId = $itemData['stock_in_id'] ?? null;
                $parentStock = $stockInId ? StockDetails::where('stock_id', $stockInId)->lockForUpdate()->firstOrFail() : null;

                $grams = $itemData['grams'];
                $fromTouch = $itemData['from_touch'];
                // One touch (the legacy Item Change, agreed 2026-12-24): the
                // legacy screen copies Touch into its hidden Req Touch, so the
                // gold enters the new item at the touch it left the old one
                // and purity doesn't change. A sent req_touch is ignored.
                $reqTouch = $fromTouch;
                $fromItemId = $itemData['from_item_id'];
                $toItemId = $itemData['to_item_id'];
                $remarks = $itemData['remarks'] ?? null;
                $itemRemarks = $itemData['item_remarks'] ?? null;

                if ($parentStock && (int) $parentStock->given_to !== (int) $user->user_id) {
                    throw new \InvalidArgumentException("Lot #{$stockInId} isn't in your stock.");
                }
                if ($parentStock && (int) $parentStock->item_id !== (int) $fromItemId) {
                    throw new \InvalidArgumentException("Lot #{$stockInId} is a different item from the one being changed.");
                }

                // Total = grams × touch ÷ 100 (legacy), always worked out here.
                $totalPurity = $this->div($this->mul($grams, $reqTouch), '100');
                // What leaves the From item: its grams at the From touch.
                $fromPurity = $this->div($this->mul($grams, $fromTouch), '100');

                // Snapshot OB
                $obSnapshot = [
                    'given_by_details' => [
                        'ob' => $this->buildUserItemDetails($user->user_id, $fromItemId, $toItemId, 'ob'),
                    ]
                ];

                // Parent stock balance before change
                $stockInOb = 0;
                $stockInCb = 0;
                $stockInObPurity = 0;
                $stockInCbPurity = 0;

                if ($parentStock) {
                    $stockInOb = $parentStock->balance;
                    $stockInCb = $this->sub($parentStock->balance, $grams);
                    $stockInObPurity = $this->div($this->mul($stockInOb, $parentStock->touch), '100');
                    $stockInCbPurity = $this->div($this->mul($stockInCb, $parentStock->touch), '100');
                }

                // 1. Create OUT stock details record (for from_item_id)
                $outStock = StockDetails::create([
                    'item_id' => $fromItemId,
                    'given_by' => $user->user_id,
                    'given_to' => $user->user_id,
                    'type' => 'ITEMCHANGE',
                    'entry_type' => 'NORMAL',
                    'stock_type' => 'OUT',
                    'grams' => $grams,
                    'touch' => $fromTouch,
                    'purity' => $fromPurity,
                    'remarks' => $remarks ?? ("Item Change from: " . $fromItemId),
                    'item_remarks' => $itemRemarks,
                    'balance' => $grams,
                    'stock_in_id' => $parentStock ? $parentStock->stock_id : null,
                    'added_by' => $addedBy,
                    'to_item_id' => $toItemId,
                    'given_by_item_grams_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_to_item_grams_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_grams'] ?? 0,
                    'given_by_item_purity_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'given_to_item_purity_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_purity'] ?? 0,
                    'stock_in_ob' => $stockInOb,
                    'stock_in_cb' => $stockInCb,
                    'stock_in_ob_purity' => $stockInObPurity,
                    'stock_in_cb_purity' => $stockInCbPurity,
                    'added_at' => $addedAt,
                    'created_at' => $addedAt,
                    'updated_at' => $addedAt,
                ]);

                // 2. Create IN stock details record (for to_item_id)
                $inStock = StockDetails::create([
                    'item_id' => $toItemId,
                    'given_by' => $user->user_id,
                    'given_to' => $user->user_id,
                    'type' => 'ITEMCHANGE',
                    'entry_type' => 'NORMAL',
                    'stock_type' => 'IN',
                    'grams' => $grams,
                    'touch' => $reqTouch,
                    'purity' => $totalPurity,
                    'remarks' => $remarks ?? ("Item Change to: " . $toItemId),
                    'item_remarks' => $itemRemarks,
                    'balance' => $grams,
                    'stock_in_id' => $parentStock ? $parentStock->stock_id : null,
                    'added_by' => $addedBy,
                    'to_item_id' => $fromItemId,
                    'given_by_item_grams_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_to_item_grams_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_grams'] ?? 0,
                    'given_by_item_purity_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'given_to_item_purity_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_purity'] ?? 0,
                    'stock_in_ob' => $stockInOb,
                    'stock_in_cb' => $stockInCb,
                    'stock_in_ob_purity' => $stockInObPurity,
                    'stock_in_cb_purity' => $stockInCbPurity,
                    'added_at' => $addedAt,
                    'created_at' => $addedAt,
                    'updated_at' => $addedAt,
                ]);

                // Deduct balance from parent stock details record
                if ($parentStock) {
                    $parentStock->balance = $this->sub($parentStock->balance, $grams);
                    if (bccomp((string)$parentStock->balance, '0', 4) <= 0) {
                        $parentStock->is_completed = true;
                    }
                    $parentStock->save();
                }

                // Update item-specific user mappings balances
                // OUT mapping update
                $this->updateUserItemBalance($user->user_id, $fromItemId, "-$grams", "-$fromPurity");
                // IN mapping update
                $this->updateUserItemBalance($user->user_id, $toItemId, $grams, $totalPurity);

                // Keep the user's overall totals equal to the sum of their item
                // totals, as every other stock movement does. The same grams
                // leave one item and enter the other, so grams don't change;
                // purity moves by the difference between the two touches.
                // (Until 2026-11-13 only the item totals moved.)
                $user->purity_grand_total = $this->add($this->sub($user->purity_grand_total, $fromPurity), $totalPurity);
                $user->save();

                // Snapshot CB
                $cbSnapshot = [
                    'given_by_details' => [
                        'cb' => $this->buildUserItemDetails($user->user_id, $fromItemId, $toItemId, 'cb'),
                    ]
                ];

                $snapshot = array_merge_recursive($obSnapshot, $cbSnapshot);

                // Save CB snapshot directly on model using saveQuietly
                $outStock->obcb_details = $snapshot;
                $outStock->given_by_item_grams_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_grams'] ?? 0;
                $outStock->given_to_item_grams_cb = $cbSnapshot['given_by_details']['cb']['to_item_details']['cb_grams'] ?? 0;
                $outStock->given_by_item_purity_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_purity'] ?? 0;
                $outStock->given_to_item_purity_cb = $cbSnapshot['given_by_details']['cb']['to_item_details']['cb_purity'] ?? 0;
                $outStock->saveQuietly();

                $inStock->obcb_details = $snapshot;
                $inStock->given_by_item_grams_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_grams'] ?? 0;
                $inStock->given_to_item_grams_cb = $cbSnapshot['given_by_details']['cb']['to_item_details']['cb_grams'] ?? 0;
                $inStock->given_by_item_purity_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_purity'] ?? 0;
                $inStock->given_to_item_purity_cb = $cbSnapshot['given_by_details']['cb']['to_item_details']['cb_purity'] ?? 0;
                $inStock->saveQuietly();

                // Record Item Change History
                $history = ItemChangeHistory::create([
                    'from_item_id' => $fromItemId,
                    'to_item_id' => $toItemId,
                    'grams' => $grams,
                    'from_touch' => $fromTouch,
                    'req_touch' => $reqTouch,
                    'total' => $totalPurity,
                    'change_type' => 'ITEMCHANGE',
                    'out_stock_id' => $outStock->stock_id,
                    'in_stock_id' => $inStock->stock_id,
                    'added_at' => $addedAt,
                ]);

                $createdHistories[] = $history;
            }

            // Invalidate user balance cache
            Cache::forget("user:{$user->user_id}:balances");

            SystemLogService::log(
                'STOCK',
                'ITEM_CHANGE',
                $addedBy,
                count($createdHistories) > 0 ? $createdHistories[0]->history_id ?? $createdHistories[0]->id : null,
                'item_change_histories',
                "Item Change executed for User #{$user->user_id} with " . count($createdHistories) . " items",
                $data,
                ['user_id' => $user->user_id, 'items_count' => count($createdHistories)]
            );

            return $createdHistories;
        });
    }

    /**
     * 3. Item conversion submodule (Item Conversion) - supports dynamic arrays
     *
     * Always on the acting user's own stock (2026-11-13), like Item Change:
     * $addedBy, the logged-in user, is the user whose items convert. A lot
     * (stock_in_id) must be one of theirs and of the source item.
     */
    public function createItemConversion(array $data, int $addedBy): array
    {
        return DB::transaction(function () use ($data, $addedBy) {
            $user = UserDetail::where('user_id', $addedBy)->lockForUpdate()->firstOrFail();
            $addedAt = isset($data['added_at']) ? \Illuminate\Support\Carbon::parse($data['added_at']) : now();

            // "Stock Not Available" (legacy, agreed 2026-12-24), except for the
            // items that open the lot picker (Metal), which the legacy screen
            // doesn't check here either.
            $lotPickerItems = \App\Support\LotPickerItems::ids();
            $this->assertItemsAvailable($user->user_id, $this->gramsByItem(
                $data['items'],
                'source_item_id',
                'source_grams',
                fn (array $row) => !in_array((int) $row['source_item_id'], $lotPickerItems, true),
            ));

            $createdConversions = [];

            // Billing entry
            $overallBill = OverAllBill::create([
                'is_active' => true,
                'is_cash_updated' => false,
                'created_at' => $addedAt,
                'updated_at' => $addedAt,
            ]);

            $billingEntry = BillingEntry::create([
                'over_all_bill_id' => $overallBill->id,
                'type' => 'OUT',
                'head_id' => $addedBy,
                'user_id' => $addedBy,
                'ob_purity' => 0,
                'ob_grams' => 0,
                'from_ob_purity' => 0,
                'from_ob_grams' => 0,
                'added_at' => $addedAt,
                'created_at' => $addedAt,
                'updated_at' => $addedAt,
            ]);

            foreach ($data['items'] as $itemData) {
                $stockInId = $itemData['stock_in_id'] ?? null;
                $sourceItemId = $itemData['source_item_id'];
                $targetItemId = $itemData['target_item_id'];
                $sourceGrams = $itemData['source_grams'];
                $sourceTouch = $itemData['source_touch'];
                $targetTouch = $itemData['target_touch'];
                $remarks = $itemData['remarks'] ?? null;
                $itemRemarks = $itemData['item_remarks'] ?? null;

                // formula: total (converted_grams) = source_grams * (source_touch / target_touch)
                $convertedGrams = $this->div($this->mul($sourceGrams, $sourceTouch), $targetTouch);
                $outPurity = $itemData['purity'] ?? $this->div($this->mul($sourceGrams, $sourceTouch), '100');
                $inPurity = $itemData['purity'] ?? $this->div($this->mul($convertedGrams, $targetTouch), '100');

                // Snapshot OB
                $obSnapshot = [
                    'given_by_details' => [
                        'ob' => $this->buildUserItemDetails($user->user_id, $sourceItemId, $targetItemId, 'ob'),
                    ]
                ];

                $stockInOb = null;
                $stockInCb = null;
                $stockInObPurity = null;
                $stockInCbPurity = null;
                $parentStock = null;

                if ($stockInId) {
                    $parentStock = StockDetails::where('stock_id', $stockInId)->lockForUpdate()->first();
                    if ($parentStock && (int) $parentStock->given_to !== (int) $user->user_id) {
                        throw new \InvalidArgumentException("Lot #{$stockInId} isn't in your stock.");
                    }
                    if ($parentStock && (int) $parentStock->item_id !== (int) $sourceItemId) {
                        throw new \InvalidArgumentException("Lot #{$stockInId} is a different item from the one being converted.");
                    }
                    if ($parentStock) {
                        $stockInOb = $parentStock->balance;
                        $stockInCb = $this->sub($parentStock->balance, $sourceGrams);
                        $stockInObPurity = $this->div($this->mul($stockInOb, $parentStock->touch), '100');
                        $stockInCbPurity = $this->div($this->mul($stockInCb, $parentStock->touch), '100');
                    }
                }

                // 1. Create OUT stock details record
                $outStock = StockDetails::create([
                    'item_id' => $sourceItemId,
                    'given_by' => $user->user_id,
                    'given_to' => $user->user_id,
                    'type' => 'ITEMCONVERSION',
                    'entry_type' => 'NORMAL',
                    'stock_type' => 'OUT',
                    'grams' => $sourceGrams,
                    'touch' => $sourceTouch,
                    'purity' => $outPurity,
                    'remarks' => $remarks ?? ("Item Conversion from: " . $sourceItemId),
                    'item_remarks' => $itemRemarks,
                    'balance' => $sourceGrams,
                    'stock_in_id' => $stockInId,
                    'bill_id' => $billingEntry->bill_id,
                    'added_by' => $addedBy,
                    'to_item_id' => $targetItemId,
                    'given_by_item_grams_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_to_item_grams_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_grams'] ?? 0,
                    'given_by_item_purity_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'given_to_item_purity_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_purity'] ?? 0,
                    'stock_in_ob' => $stockInOb,
                    'stock_in_cb' => $stockInCb,
                    'stock_in_ob_purity' => $stockInObPurity,
                    'stock_in_cb_purity' => $stockInCbPurity,
                    'added_at' => $addedAt,
                    'created_at' => $addedAt,
                    'updated_at' => $addedAt,
                ]);

                // 2. Create IN stock details record
                $inStock = StockDetails::create([
                    'item_id' => $targetItemId,
                    'given_by' => $user->user_id,
                    'given_to' => $user->user_id,
                    'type' => 'ITEMCONVERSION',
                    'entry_type' => 'NORMAL',
                    'stock_type' => 'IN',
                    'grams' => $convertedGrams,
                    'touch' => $targetTouch,
                    'purity' => $inPurity,
                    'remarks' => $remarks ?? ("Item Conversion to: " . $targetItemId),
                    'item_remarks' => $itemRemarks,
                    'balance' => $convertedGrams,
                    'stock_in_id' => $stockInId,
                    'bill_id' => $billingEntry->bill_id,
                    'added_by' => $addedBy,
                    'to_item_id' => $sourceItemId,
                    'given_by_item_grams_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_to_item_grams_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_grams'] ?? 0,
                    'given_by_item_purity_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'given_to_item_purity_op' => $obSnapshot['given_by_details']['ob']['to_item_details']['ob_purity'] ?? 0,
                    'stock_in_ob' => $stockInOb,
                    'stock_in_cb' => $stockInCb,
                    'stock_in_ob_purity' => $stockInObPurity,
                    'stock_in_cb_purity' => $stockInCbPurity,
                    'added_at' => $addedAt,
                    'created_at' => $addedAt,
                    'updated_at' => $addedAt,
                ]);

                if ($parentStock) {
                    $parentStock->balance = $this->sub($parentStock->balance, $sourceGrams);
                    if (bccomp((string)$parentStock->balance, '0', 4) <= 0) {
                        $parentStock->is_completed = true;
                    }
                    $parentStock->save();
                }

                // Update mapping balances
                $this->updateUserItemBalance($user->user_id, $sourceItemId, "-$sourceGrams", "-$outPurity");
                $this->updateUserItemBalance($user->user_id, $targetItemId, $convertedGrams, $inPurity);

                // Keep the user's overall totals equal to the sum of their item
                // totals, as every other stock movement does. Grams change
                // (source grams out, converted grams in); purity moves by the
                // difference too, which is nil when the formula is used.
                // (Until 2026-11-13 only the item totals moved.)
                $user->grams_grand_total = $this->add($this->sub($user->grams_grand_total, $sourceGrams), $convertedGrams);
                $user->purity_grand_total = $this->add($this->sub($user->purity_grand_total, $outPurity), $inPurity);
                $user->save();

                // Snapshot CB
                $cbSnapshot = [
                    'given_by_details' => [
                        'cb' => $this->buildUserItemDetails($user->user_id, $sourceItemId, $targetItemId, 'cb'),
                    ]
                ];

                $snapshot = array_merge_recursive($obSnapshot, $cbSnapshot);

                // Save CB snapshots and direct CB columns. The target item's
                // CB is in given_by_details.cb.to_item_details (there is no
                // given_to_details here: it's one user); it used to read
                // given_to_details and always save 0.
                $targetCbGrams = $cbSnapshot['given_by_details']['cb']['to_item_details']['cb_grams'] ?? 0;
                $targetCbPurity = $cbSnapshot['given_by_details']['cb']['to_item_details']['cb_purity'] ?? 0;

                $outStock->obcb_details = $snapshot;
                $outStock->given_by_item_grams_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_grams'] ?? 0;
                $outStock->given_to_item_grams_cb = $targetCbGrams;
                $outStock->given_by_item_purity_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_purity'] ?? 0;
                $outStock->given_to_item_purity_cb = $targetCbPurity;
                $outStock->saveQuietly();

                $inStock->obcb_details = $snapshot;
                $inStock->given_by_item_grams_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_grams'] ?? 0;
                $inStock->given_to_item_grams_cb = $targetCbGrams;
                $inStock->given_by_item_purity_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_purity'] ?? 0;
                $inStock->given_to_item_purity_cb = $targetCbPurity;
                $inStock->saveQuietly();

                // Save Gold Conversion record
                $conversion = GoldConversion::create([
                    'source_item_id' => $sourceItemId,
                    'target_item_id' => $targetItemId,
                    'source_grams' => $sourceGrams,
                    'source_touch' => $sourceTouch,
                    'target_touch' => $targetTouch,
                    'converted_grams' => $convertedGrams,
                    // The legacy Alloy column (agreed 2026-12-24): total − grams.
                    'alloy_grams' => $this->sub($convertedGrams, $sourceGrams),
                    'out_stock_id' => $outStock->stock_id,
                    'in_stock_id' => $inStock->stock_id,
                    'billing_entry_id' => $billingEntry->bill_id,
                    'added_at' => $addedAt,
                ]);

                // Create alloy records if present
                if (isset($itemData['alloys']) && is_array($itemData['alloys'])) {
                    foreach ($itemData['alloys'] as $alloyData) {
                        GoldConversionAlloy::create([
                            'conversion_id' => $conversion->id,
                            'alloy_item_id' => $alloyData['alloy_item_id'],
                            'alloy_percentage' => $alloyData['alloy_percentage'],
                            'alloy_grams' => $alloyData['alloy_grams'],
                            'created_at' => $addedAt,
                        ]);
                    }
                }

                $createdConversions[] = $conversion;
            }

            Cache::forget("user:{$user->user_id}:balances");

            SystemLogService::log(
                'STOCK',
                'ITEM_CONVERSION',
                $addedBy,
                count($createdConversions) > 0 ? $createdConversions[0]->id : null,
                'gold_conversions',
                "Item Conversion executed for User #{$user->user_id} with " . count($createdConversions) . " items",
                $data,
                ['user_id' => $user->user_id, 'items_count' => count($createdConversions)]
            );

            return $createdConversions;
        });
    }

    /**
     * 4. Goldsmith Outward transaction (GMS Out) - outsourced to worker - supports dynamic arrays
     */
    public function createGmsOut(array $data, int $addedBy): array
    {
        return DB::transaction(function () use ($data, $addedBy) {
            // Locked, as Stock Out: the balance check below reads them.
            $givenBy = UserDetail::where('user_id', $data['given_by'] ?? $addedBy)->lockForUpdate()->firstOrFail(); // head/creator
            $givenTo = UserDetail::where('user_id', $data['given_to'])->lockForUpdate()->firstOrFail(); // goldsmith worker
            $addedAt = isset($data['added_at']) ? \Illuminate\Support\Carbon::parse($data['added_at']) : now();

            // "Stock Not Available" (the legacy GMS OUT dialog, 2026-12-24).
            $this->assertItemsAvailable($givenBy->user_id, $this->gramsByItem($data['items'], 'item_id', 'grams'));

            $createdGms = [];

            foreach ($data['items'] as $itemData) {
                $itemId = $itemData['item_id'];
                $grams = $itemData['grams'];
                $stone = $itemData['stone'] ?? 0;
                $thread = $itemData['thread'] ?? 0;
                $wastage = $itemData['wastage'] ?? 0;
                $hallMark = $itemData['hall_mark'];
                $mtouch = $itemData['mtouch'] ?? 0;
                $mtouchWastage = $itemData['mtouch_wastage'] ?? 0;
                $noOfPcs = $itemData['no_of_pcs'] ?? null;
                $remarks = $itemData['remarks'] ?? null;
                $itemRemarks = $itemData['item_remarks'] ?? null;
                $itemAddedAt = isset($itemData['added_at']) ? \Illuminate\Support\Carbon::parse($itemData['added_at']) : $addedAt;

                // Net grams = grams - stone - thread
                $netGrams = $this->sub($grams, $this->add($stone, $thread));
                // Wastage grams = netGrams * (wastage / 100) (or use frontend wValue/waste_value)
                $wastageGrams = $itemData['waste_value'] ?? $itemData['wValue'] ?? $this->div($this->mul($netGrams, $wastage), '100');
                // Calculated Purity = (netGrams + wastageGrams) * (hallMark / 100) (or use frontend purity)
                $purity = $itemData['purity'] ?? $this->div($this->mul($this->add($netGrams, $wastageGrams), $hallMark), '100');

                // Snapshot OB details
                $obSnapshot = [
                    'given_by_details' => [
                        'ob' => $this->buildUserItemDetails($givenBy->user_id, $itemId, null, 'ob'),
                    ],
                    'given_to_details' => [
                        'ob' => $this->buildUserItemDetails($givenTo->user_id, $itemId, null, 'ob'),
                    ]
                ];

                // Create StockDetails row
                $stock = StockDetails::create([
                    'item_id' => $itemId,
                    'given_by' => $givenBy->user_id,
                    'given_to' => $givenTo->user_id,
                    'type' => 'GMS',
                    'entry_type' => 'NORMAL',
                    'stock_type' => 'OUT',
                    'grams' => $grams,
                    'no_of_pcs' => $noOfPcs,
                    'touch' => $hallMark,
                    'purity' => $purity,
                    'remarks' => $remarks,
                    'item_remarks' => $itemRemarks,
                    'waste_total' => $wastage,
                    'waste_value' => $wastageGrams,
                    'mtouch' => $mtouch,
                    'gms_mtouch' => $mtouch,
                    'gms_mthouch_wastage' => $mtouchWastage,
                    'balance' => $grams,
                    'added_by' => $addedBy,
                    'given_by_item_grams_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_to_item_grams_op' => $obSnapshot['given_to_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_by_item_purity_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'given_to_item_purity_op' => $obSnapshot['given_to_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'added_at' => $itemAddedAt,
                    'created_at' => $itemAddedAt,
                    'updated_at' => $itemAddedAt,
                ]);

                // Create GmsHistory row
                $gmsHistory = GmsHistory::create([
                    'item_id' => $itemId,
                    'grams' => $grams,
                    'stone' => $stone,
                    'thread' => $thread,
                    'mtouch' => $mtouch,
                    'mtouch_wastage' => $mtouchWastage,
                    'wastage' => $wastage,
                    'hall_mark' => $hallMark,
                    'total' => $purity,
                    'gms_type' => 'OUT',
                    'gms_stock_out_id' => $stock->stock_id,
                    'added_at' => $itemAddedAt,
                ]);

                // Update balances: deduct head, add worker
                $givenBy->grams_grand_total = $this->sub($givenBy->grams_grand_total, $grams);
                $givenBy->purity_grand_total = $this->sub($givenBy->purity_grand_total, $purity);
                $givenBy->save();

                $this->updateUserItemBalance($givenBy->user_id, $itemId, "-$grams", "-$purity");

                $givenTo->grams_grand_total = $this->add($givenTo->grams_grand_total, $grams);
                $givenTo->purity_grand_total = $this->add($givenTo->purity_grand_total, $purity);
                $givenTo->save();

                $this->updateUserItemBalance($givenTo->user_id, $itemId, $grams, $purity);

                // Snapshot CB details
                $cbSnapshot = [
                    'given_by_details' => [
                        'cb' => $this->buildUserItemDetails($givenBy->user_id, $itemId, null, 'cb'),
                    ],
                    'given_to_details' => [
                        'cb' => $this->buildUserItemDetails($givenTo->user_id, $itemId, null, 'cb'),
                    ]
                ];

                $snapshot = array_merge_recursive($obSnapshot, $cbSnapshot);

                // Save CB snapshot directly on model and CB columns
                $stock->obcb_details = $snapshot;
                $stock->given_by_item_grams_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_grams'] ?? 0;
                $stock->given_to_item_grams_cb = $cbSnapshot['given_to_details']['cb']['item_details']['cb_grams'] ?? 0;
                $stock->given_by_item_purity_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_purity'] ?? 0;
                $stock->given_to_item_purity_cb = $cbSnapshot['given_to_details']['cb']['item_details']['cb_purity'] ?? 0;
                $stock->saveQuietly();

                $createdGms[] = $gmsHistory;
            }

            Cache::forget("user:{$givenBy->user_id}:balances");
            Cache::forget("user:{$givenTo->user_id}:balances");

            SystemLogService::log(
                'STOCK',
                'GMS_OUT',
                $addedBy,
                count($createdGms) > 0 ? $createdGms[0]->gms_history_id ?? $createdGms[0]->id : null,
                'gms_histories',
                "GMS OUT registered with " . count($createdGms) . " items from User #{$givenBy->user_id} to User #{$givenTo->user_id}",
                $data,
                ['items_count' => count($createdGms), 'given_by' => $givenBy->user_id, 'given_to' => $givenTo->user_id]
            );

            return $createdGms;
        }, 5);
    }

    /**
     * 5. Swaps out piece-based wastage to a worker (Numeric Wastage Out) - supports dynamic arrays
     */
    public function createNumericWaste(array $data, int $addedBy): array
    {
        return DB::transaction(function () use ($data, $addedBy) {
            // Locked like Numeric Wastage In: the cash snapshots read these balances.
            $givenBy = UserDetail::where('user_id', $data['given_by'] ?? $addedBy)->lockForUpdate()->firstOrFail();
            $givenTo = UserDetail::where('user_id', $data['given_to'])->lockForUpdate()->firstOrFail();
            $addedAt = isset($data['added_at']) ? \Illuminate\Support\Carbon::parse($data['added_at']) : now();

            // "Stock Not Available" (the legacy Numeric Wastage OUT dialog, 2026-12-24).
            $this->assertItemsAvailable($givenBy->user_id, $this->gramsByItem($data['items'], 'item_id', 'grams'));

            $createdWastages = [];

            foreach ($data['items'] as $itemData) {
                $itemId = $itemData['item_id'];
                $grams = $itemData['grams'];
                $touch = $itemData['touch'];
                $noOfPcs = $itemData['no_of_pcs'];
                $amountPcs = $itemData['amount_pcs'] ?? 0;
                $wasteId = $itemData['waste_id'] ?? null;
                $remarks = $itemData['remarks'] ?? null;
                $itemRemarks = $itemData['item_remarks'] ?? null;
                $itemAddedAt = isset($itemData['added_at']) ? \Illuminate\Support\Carbon::parse($itemData['added_at']) : $addedAt;

                $wastageValue = $itemData['waste_total'] ?? 0; // wastage per pc
                // Calculated WValue (wastage total weight)
                $wastageTotal = $itemData['waste_value'] ?? $itemData['wValue'] ?? $this->mul($noOfPcs, $wastageValue);
                $amount = $itemData['amount'] ?? $this->mul($noOfPcs, $amountPcs);

                // purity = (grams + wastageTotal) * (touch / 100) (or use frontend purity)
                $purity = $itemData['purity'] ?? $this->div($this->mul($this->add($grams, $wastageTotal), $touch), '100');

                // Snapshot OB details
                $obSnapshot = [
                    'given_by_details' => [
                        'ob' => $this->buildUserItemDetails($givenBy->user_id, $itemId, null, 'ob'),
                    ],
                    'given_to_details' => [
                        'ob' => $this->buildUserItemDetails($givenTo->user_id, $itemId, null, 'ob'),
                    ]
                ];

                // Create StockDetails row
                $stock = StockDetails::create([
                    'item_id' => $itemId,
                    'given_by' => $givenBy->user_id,
                    'given_to' => $givenTo->user_id,
                    'type' => 'NUMERICWASTE',
                    'entry_type' => 'NORMAL',
                    'stock_type' => 'OUT',
                    'grams' => $grams,
                    'no_of_pcs' => $noOfPcs,
                    'touch' => $touch,
                    'purity' => $purity,
                    'remarks' => $remarks,
                    'item_remarks' => $itemRemarks,
                    'waste_id' => $wasteId,
                    'waste_total' => $wastageValue,
                    'waste_value' => $wastageTotal,
                    'mtouch' => $amountPcs,
                    'balance' => $grams,
                    'added_by' => $addedBy,
                    'given_by_item_grams_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_to_item_grams_op' => $obSnapshot['given_to_details']['ob']['item_details']['ob_grams'] ?? 0,
                    'given_by_item_purity_op' => $obSnapshot['given_by_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'given_to_item_purity_op' => $obSnapshot['given_to_details']['ob']['item_details']['ob_purity'] ?? 0,
                    'added_at' => $itemAddedAt,
                    'created_at' => $itemAddedAt,
                    'updated_at' => $itemAddedAt,
                ]);

                // Handle Cash Transaction mapping if enabled
                $cashTxnId = null;
                if ($amountPcs > 0) {
                    $cashAmount = $this->mul($noOfPcs, $amountPcs);

                    $cashTxn = CashTxnDetail::create([
                        'type' => 'EXPENSE',
                        'recipient_id' => $givenTo->user_id, // worker receives cash
                        'sender_id' => $givenBy->user_id, // head admin pays cash
                        'amount' => $cashAmount,
                        // head (sender) and worker (recipient) cash/RTGS before and after
                        ...$this->cashOnHandSnapshots($givenBy, $givenTo, $cashAmount),
                        'payment_method' => 'CASH_ON_HAND',
                        'remarks' => "NUMERIC_WASTAGE EXPENSE (ID : {$stock->stock_id})",
                        'added_by' => $addedBy,
                    ]);

                    $cashTxnId = $cashTxn->txn_id;

                    // Deduct from head (givenBy)
                    $givenBy->rak_cash_balance = $this->sub($givenBy->rak_cash_balance, $cashAmount);
                    // Add to worker (givenTo)
                    $givenTo->rak_cash_balance = $this->add($givenTo->rak_cash_balance, $cashAmount);
                }

                // Update balances: deduct head, add worker
                $givenBy->grams_grand_total = $this->sub($givenBy->grams_grand_total, $grams);
                $givenBy->purity_grand_total = $this->sub($givenBy->purity_grand_total, $purity);
                $givenBy->save();

                $this->updateUserItemBalance($givenBy->user_id, $itemId, "-$grams", "-$purity");

                $givenTo->grams_grand_total = $this->add($givenTo->grams_grand_total, $grams);
                $givenTo->purity_grand_total = $this->add($givenTo->purity_grand_total, $purity);
                $givenTo->save();

                $this->updateUserItemBalance($givenTo->user_id, $itemId, $grams, $purity);

                // Snapshot CB details
                $cbSnapshot = [
                    'given_by_details' => [
                        'cb' => $this->buildUserItemDetails($givenBy->user_id, $itemId, null, 'cb'),
                    ],
                    'given_to_details' => [
                        'cb' => $this->buildUserItemDetails($givenTo->user_id, $itemId, null, 'cb'),
                    ]
                ];

                $snapshot = array_merge_recursive($obSnapshot, $cbSnapshot);

                // Save CB snapshot and CB columns
                $stock->obcb_details = $snapshot;
                $stock->given_by_item_grams_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_grams'] ?? 0;
                $stock->given_to_item_grams_cb = $cbSnapshot['given_to_details']['cb']['item_details']['cb_grams'] ?? 0;
                $stock->given_by_item_purity_cb = $cbSnapshot['given_by_details']['cb']['item_details']['cb_purity'] ?? 0;
                $stock->given_to_item_purity_cb = $cbSnapshot['given_to_details']['cb']['item_details']['cb_purity'] ?? 0;
                $stock->saveQuietly();

                $nw = NumericWastage::create([
                    'item_id' => $itemId,
                    'grams' => $grams,
                    'touch' => $touch,
                    'no_of_pcs' => $noOfPcs,
                    'wastage_value' => $wastageValue,
                    'wastage_total' => $wastageTotal,
                    'type' => 'OUT',
                    'stock_id' => $stock->stock_id,
                    'amount' => $amount,
                    'cash_txn_id' => $cashTxnId,
                    'added_at' => $itemAddedAt,
                ]);

                $createdWastages[] = $nw;
            }

            Cache::forget("user:{$givenBy->user_id}:balances");
            Cache::forget("user:{$givenTo->user_id}:balances");

            SystemLogService::log(
                'STOCK',
                'NUMERIC_WASTE_OUT',
                $addedBy,
                count($createdWastages) > 0 ? $createdWastages[0]->id : null,
                'numeric_wastages',
                "Numeric Wastage OUT registered with " . count($createdWastages) . " items from User #{$givenBy->user_id} to User #{$givenTo->user_id}",
                $data,
                ['items_count' => count($createdWastages), 'given_by' => $givenBy->user_id, 'given_to' => $givenTo->user_id]
            );

            return $createdWastages;
        }, 5);
    }

    /**
     * 6. Hide specific stock details and their parent
     */
    public function hideStocks(array $stockIds, array $stockInIds = []): void
    {
        $this->setHidden($stockIds, $stockInIds, true);
    }

    public function unhideStocks(array $stockIds, array $stockInIds = []): void
    {
        $this->setHidden($stockIds, $stockInIds, false);
    }

    /**
     * Hide / Unhide: $stockIds are stock_details rows (each also sets its
     * parent lot, stock_in_id); $stockInIds are Stock In / GMS In / Numeric
     * Wastage In entries in stock_in_details (2026-12-10), which have no
     * parent lot. Never a delete: balances are untouched.
     */
    private function setHidden(array $stockIds, array $stockInIds, bool $hidden): void
    {
        DB::transaction(function () use ($stockIds, $stockInIds, $hidden) {
            foreach ($stockIds as $id) {
                $stock = StockDetails::findOrFail($id);
                $stock->is_hided = $hidden;
                $stock->save();

                // If parent stock_in_id is linked, (un)hide it as well
                if ($stock->stock_in_id) {
                    $parent = StockDetails::find($stock->stock_in_id);
                    if ($parent) {
                        $parent->is_hided = $hidden;
                        $parent->save();
                    }
                }
            }

            foreach ($stockInIds as $id) {
                $entry = StockInDetail::findOrFail($id);
                $entry->is_hided = $hidden;
                $entry->save();
            }

            $verb = $hidden ? 'Hidden' : 'Unhidden';
            if ($stockIds) {
                SystemLogService::log(
                    'STOCK',
                    $hidden ? 'STOCK_HIDE' : 'STOCK_UNHIDE',
                    null,
                    $stockIds[0],
                    'stock_details',
                    "{$verb} " . count($stockIds) . " stock records",
                    ['stock_ids' => $stockIds]
                );
            }
            if ($stockInIds) {
                SystemLogService::log(
                    'STOCK',
                    $hidden ? 'STOCK_HIDE' : 'STOCK_UNHIDE',
                    null,
                    $stockInIds[0],
                    'stock_in_details',
                    "{$verb} " . count($stockInIds) . " stock in records",
                    ['stock_in_ids' => $stockInIds]
                );
            }
        });
    }

    /**
     * 7. Cash / RTGS Transfer (Cash Out)
     */
    public function createCashOut(array $data, int $addedBy): CashTxnDetail
    {
        return DB::transaction(function () use ($data, $addedBy) {
            $givenBy = UserDetail::where('user_id', $addedBy)->lockForUpdate()->firstOrFail(); // head/sender
            $givenTo = UserDetail::where('user_id', $data['given_to'])->lockForUpdate()->firstOrFail(); // employee/receiver
            $amount = $data['amount'];
            $remarks = $data['remarks'] ?? null;

            // Create cash transaction record
            $cashTxn = CashTxnDetail::create([
                'type' => 'EXPENSE',
                'recipient_id' => $givenTo->user_id,
                'sender_id' => $givenBy->user_id,
                'amount' => $amount,
                ...$this->cashOnHandSnapshots($givenBy, $givenTo, $amount),
                'payment_method' => 'CASH_ON_HAND',
                'remarks' => $remarks,
                'added_by' => $addedBy,
            ]);

            // Deduct cash from sender
            $givenBy->rak_cash_balance = $this->sub($givenBy->rak_cash_balance, $amount);
            $givenBy->save();

            // Add cash to receiver
            $givenTo->rak_cash_balance = $this->add($givenTo->rak_cash_balance, $amount);
            $givenTo->save();

            // Paying a salary person records it in Salary Given Details (2026-12-10).
            \App\Support\SalaryGivenSync::recordCashPayment($cashTxn, $givenTo);

            // Invalidate user balance cache for both
            Cache::forget("user:{$givenBy->user_id}:balances");
            Cache::forget("user:{$givenTo->user_id}:balances");

            SystemLogService::log(
                'STOCK',
                'STOCK_CASH_OUT',
                $addedBy,
                $cashTxn->txn_id,
                'cash_txn_details',
                "Stock Cash Out of {$amount} from User #{$givenBy->user_id} to User #{$givenTo->user_id}",
                $data,
                ['amount' => $amount, 'sender_id' => $givenBy->user_id, 'recipient_id' => $givenTo->user_id]
            );

            return $cashTxn;
        });
    }
}
