<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockDetails;
use App\Models\StockInDetail;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Stock In / GMS In / Numeric Wastage In entries (stock_in_details) show in
 * every listing next to the stock_details rows (agreed 2026-12-10):
 * Transaction History, One Day Action, Items OB CB, Consolidated and ID
 * Wise. Each row carries `source` (stock | stock_in), because the two tables
 * number their ids separately. Hide / Unhide take both kinds, and Transaction
 * History leaves hidden rows out unless `hidden=1` asks for only them.
 */
class StockLedgerListingsTest extends TestCase
{
    use RefreshDatabase;

    private int $head;
    private int $customer;
    private StockDetails $out;
    private StockInDetail $in;

    protected function setUp(): void
    {
        parent::setUp();

        $this->head = $this->makeUser('sl_head', Role::create(['role' => 'HEAD'])->id, '9600000101')->user_id;
        $this->customer = $this->makeUser('sl_customer', Role::create(['role' => 'CUSTOMER'])->id, '9600000102')->user_id;
        $item = Item::create([
            'item_name' => 'GOLD', 'is_active' => true, 'default_touch' => 92, 'item_touch' => 92,
            'is_need_fitem_shown' => false, 'is_barcode' => false, 'is_no_barcode' => true,
        ]);

        // Same id in both tables on purpose: (source, id) is the key.
        $this->in = StockInDetail::create([
            'item_id' => $item->item_id, 'given_by' => $this->customer, 'given_to' => $this->head,
            'type' => 'NORMAL', 'entry_type' => 'NORMAL', 'stock_type' => 'IN',
            'grams' => 100, 'touch' => 92, 'purity' => 92, 'balance' => 100,
            'added_by' => $this->head, 'added_at' => now()->subMinute(),
        ]);
        $this->out = StockDetails::create([
            'item_id' => $item->item_id, 'given_by' => $this->head, 'given_to' => $this->customer,
            'type' => 'NORMAL', 'entry_type' => 'NORMAL', 'stock_type' => 'OUT',
            'grams' => 10, 'touch' => 92, 'purity' => 9.2, 'balance' => 10,
            'added_by' => $this->head, 'added_at' => now(),
        ]);
        $this->assertSame($this->in->stock_in_detail_id, $this->out->stock_id);

        Passport::actingAs(AuthUser::findOrFail($this->head));
    }

    public function test_transaction_history_lists_both_tables_newest_first(): void
    {
        $rows = $this->history("head_id={$this->head}&employee_id={$this->customer}");

        $this->assertSame([['stock', 'OUT', 10.0], ['stock_in', 'IN', 100.0]], $rows->map(fn ($r) => [$r['source'], $r['stock_type'], (float) $r['grams']])->all());
        $this->assertSame($this->customer, $rows[1]['user_id']);

        $totals = $this->getJson("/api/v1/stock-details/history?head_id={$this->head}")->json('data.totals');
        $this->assertEqualsWithDelta(110, $totals['grams'], 0.001);
    }

    public function test_hide_and_unhide_take_stock_in_entries_and_history_follows(): void
    {
        $this->postJson('/api/v1/stock/hide', ['stock_in_ids' => [$this->in->stock_in_detail_id]])->assertOk();
        $this->assertTrue((bool) $this->in->fresh()->is_hided);
        $this->assertFalse((bool) $this->out->fresh()->is_hided, 'the stock_details row with the same id is untouched');

        $this->assertSame(['stock'], $this->history("head_id={$this->head}")->pluck('source')->all());
        $hidden = $this->history("head_id={$this->head}&hidden=1");
        $this->assertSame([['stock_in', true]], $hidden->map(fn ($r) => [$r['source'], $r['is_hided']])->all());

        $this->postJson('/api/v1/stock/unhide', ['stock_in_ids' => [$this->in->stock_in_detail_id]])->assertOk();
        $this->assertFalse((bool) $this->in->fresh()->is_hided);
        $this->assertCount(2, $this->history("head_id={$this->head}"));

        // Hiding a stock_details row hides it from the history too (it used to stay listed).
        $this->postJson('/api/v1/stock/hide', ['stock_ids' => [$this->out->stock_id]])->assertOk();
        $this->assertSame(['stock_in'], $this->history("head_id={$this->head}")->pluck('source')->all());
    }

    public function test_hide_needs_at_least_one_existing_id(): void
    {
        $this->postJson('/api/v1/stock/hide', [])->assertStatus(422);
        $this->postJson('/api/v1/stock/hide', ['stock_in_ids' => [999999]])->assertStatus(422);
    }

    public function test_one_day_action_lists_stock_in_entries(): void
    {
        $records = collect($this->getJson('/api/v1/report/one-day-action?section=stock')->assertOk()->json('data.stock.records'));

        $this->assertSame(['stock', 'stock_in'], $records->pluck('source')->all());
        $this->assertSame(2, $this->getJson('/api/v1/report/one-day-action?section=stock')->json('data.stock.total_count'));
    }

    public function test_items_obcb_and_consolidated_list_stock_in_entries(): void
    {
        $obcb = collect($this->getJson("/api/v1/stock/reports/items-obcb?employee_id=user_{$this->head}")->assertOk()->json('data.records'));
        $this->assertSame([['stock', 'OUT'], ['stock_in', 'IN']], $obcb->map(fn ($r) => [$r['source'], $r['stock_type']])->all());

        $consolidated = $this->getJson("/api/v1/stock/reports/consolidated?type4=HEAD&head_user_id={$this->head}")->assertOk()->json('data');
        $this->assertSame(['stock'], collect($consolidated['out_details']['records'])->pluck('source')->all());
        $this->assertSame(['stock_in'], collect($consolidated['in_details']['records'])->pluck('source')->all());
        $this->assertEqualsWithDelta(92, $consolidated['summary']['in']['purity'], 0.001);
    }

    public function test_id_wise_opens_a_stock_in_entry_by_source(): void
    {
        $id = $this->in->stock_in_detail_id;

        $report = $this->getJson("/api/v1/stock/reports/id-wise?stock_id={$id}&source=stock_in")->assertOk()->json('data');
        $this->assertSame('stock_in', $report['stock_summary']['source']);
        $this->assertSame('IN', $report['stock_summary']['queried_type']);
        $this->assertCount(1, $report['transactions']);
        $this->assertEqualsWithDelta(100, $report['lot_details']['original_grams'], 0.001);

        // Without source, the same number is the stock_details row.
        $this->assertSame('OUT', $this->getJson("/api/v1/stock/reports/id-wise?stock_id={$id}")->json('data.stock_summary.queried_type'));

        $this->getJson("/api/v1/stock/reports/id-wise?stock_id={$id}&source=bogus")->assertStatus(422);
        $this->getJson('/api/v1/stock/reports/id-wise?stock_id=999999&source=stock_in')->assertStatus(404);
    }

    private function history(string $query): \Illuminate\Support\Collection
    {
        return collect($this->getJson("/api/v1/stock-details/history?page_size=100&{$query}")->assertOk()->json('data.transactions.data'));
    }

    private function makeUser(string $userName, int $roleId, string $phone): UserDetail
    {
        return UserDetail::create([
            'name' => $userName, 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ]);
    }
}
