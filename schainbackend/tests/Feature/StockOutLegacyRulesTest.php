<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockDetails;
use App\Models\StockInDetail;
use App\Models\UserDetail;
use App\Models\UsersItemsMapping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * The legacy Stocks screen's NEW OUT rules (agreed 2026-12-24):
 *  - purity = (grams + wastage) × touch ÷ 100;
 *  - "Stock Not Available": no more grams than the giver holds of the item;
 *  - the Fitem OUT pop-up (POST /fitems, type OUT) is a real stock out:
 *    total = grams × touch ÷ 100, wastage = grams × (touch − MTouch) ÷ 100;
 *  - the Waste and Description dropdowns read their lists from the API.
 * And on the IN side: Stock In and Auto Entry use the same purity rule,
 * Stock In keeps its bill, and Fitem IN is a real stock in.
 */
class StockOutLegacyRulesTest extends TestCase
{
    use RefreshDatabase;

    private UserDetail $head;
    private UserDetail $customer;
    private Item $gold;
    private Item $fitem;

    protected function setUp(): void
    {
        parent::setUp();

        $customerRole = Role::create(['role' => 'CUSTOMER']);
        $headRole = Role::create(['role' => 'HEAD']);

        $this->gold = $this->item('GOLD', false);
        $this->fitem = $this->item('FITEM', true);

        $this->head = $this->user('zz_so_head', $headRole->id, '9600000001');
        $this->customer = $this->user('zz_so_customer', $customerRole->id, '9600000002');

        // The head holds 100 g of GOLD (92 pure) and 20 g of FITEM (18.34 pure).
        $this->hold($this->head, $this->gold, 100, 92);
        $this->hold($this->head, $this->fitem, 20, 18.34);
        $this->head->update(['grams_grand_total' => 120, 'purity_grand_total' => 110.34]);

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
    }

    public function test_stock_out_purity_adds_the_wastage_before_the_touch(): void
    {
        // 10 g at 92 with 2 % waste: wastage 0.2 g; purity (10 + 0.2) × 92 ÷ 100 = 9.384.
        $this->postJson('/api/v1/stock/out', $this->out([[
            'item_id' => $this->gold->item_id, 'grams' => 10, 'touch' => 92, 'waste_total' => 2,
        ]]))->assertStatus(201);

        $stock = StockDetails::where('stock_type', 'OUT')->firstOrFail();
        $this->assertEqualsWithDelta(0.2, (float) $stock->waste_value, 0.00001);
        $this->assertEqualsWithDelta(9.384, (float) $stock->purity, 0.00001);
        $this->assertEqualsWithDelta(92 - 9.384, (float) $this->purityOf($this->head, $this->gold), 0.00001);
        $this->assertEqualsWithDelta(9.384, (float) $this->purityOf($this->customer, $this->gold), 0.00001);
    }

    public function test_the_waste_type_is_saved_with_the_row(): void
    {
        $wasteId = DB::table('wastage_details')->where('waste_name', 'SORAI BERADAI')->value('waste_id');

        $this->postJson('/api/v1/stock/out', $this->out([[
            'item_id' => $this->gold->item_id, 'grams' => 10, 'touch' => 92, 'waste_id' => $wasteId, 'waste_total' => 1.2,
            'item_remarks' => 'BANGLE',
        ]]))->assertStatus(201);

        $stock = StockDetails::where('stock_type', 'OUT')->firstOrFail();
        $this->assertSame((int) $wasteId, (int) $stock->waste_id);
        $this->assertSame('BANGLE', $stock->item_remarks);
        $this->assertEqualsWithDelta(0.12, (float) $stock->waste_value, 0.00001);
    }

    public function test_stock_out_refuses_more_grams_than_the_head_holds(): void
    {
        // 60 + 50 g of GOLD in two rows: each fits the 100 g, together they don't.
        $this->postJson('/api/v1/stock/out', $this->out([
            ['item_id' => $this->gold->item_id, 'grams' => 60, 'touch' => 92],
            ['item_id' => $this->gold->item_id, 'grams' => 50, 'touch' => 92],
        ]))->assertStatus(422)->assertJsonPath('message', 'Stock Not Available: GOLD has 100.000 g, 110.000 g asked for.');

        $this->assertSame(0, StockDetails::count());
        $this->assertEqualsWithDelta(100, (float) $this->gramsOf($this->head, $this->gold), 0.00001);
    }

    public function test_fitem_out_is_a_real_stock_out(): void
    {
        // 10 g at touch 92, MTouch 91.7: total 9.2, wastage 10 × (92 − 91.7) ÷ 100 = 0.03.
        $this->postJson('/api/v1/fitems', [
            'type' => 'OUT',
            'given_by' => $this->head->user_id,
            'given_to' => $this->customer->user_id,
            'items' => [['item_id' => $this->fitem->item_id, 'grams' => 10, 'touch' => 92, 'mtouch' => 91.7]],
        ])->assertStatus(201);

        $stock = StockDetails::where('type', 'FITEM')->firstOrFail();
        $this->assertSame('OUT', $stock->stock_type);
        $this->assertEqualsWithDelta(9.2, (float) $stock->purity, 0.00001);
        $this->assertEqualsWithDelta(0.03, (float) $stock->waste_value, 0.00001);
        $this->assertEqualsWithDelta(91.7, (float) $stock->mtouch, 0.00001);
        $this->assertNotNull($stock->bill_id);

        // Balances moved: 10 g and 9.2 pure from the head to the customer.
        $this->assertEqualsWithDelta(10, (float) $this->gramsOf($this->head, $this->fitem), 0.00001);
        $this->assertEqualsWithDelta(10, (float) $this->gramsOf($this->customer, $this->fitem), 0.00001);
        $this->assertEqualsWithDelta(9.2, (float) $this->purityOf($this->customer, $this->fitem), 0.00001);
        $this->assertEqualsWithDelta(110.34 - 9.2, (float) $this->head->fresh()->purity_grand_total, 0.00001);

        $history = DB::table('fitem_histories')->first();
        $this->assertSame('OUT', $history->fitem_type);
        $this->assertSame($stock->stock_id, (int) $history->fitem_stock_out_id);
        $this->assertEqualsWithDelta(0.03, (float) $history->wastage, 0.00001);

        // More than the 10 g left is refused, with nothing written.
        $this->postJson('/api/v1/fitems', [
            'type' => 'OUT',
            'given_by' => $this->head->user_id,
            'given_to' => $this->customer->user_id,
            'items' => [['item_id' => $this->fitem->item_id, 'grams' => 11, 'touch' => 92, 'mtouch' => 91.7]],
        ])->assertStatus(422)->assertJsonPath('message', 'Stock Not Available: FITEM has 10.000 g, 11.000 g asked for.');
        $this->assertSame(1, StockDetails::where('type', 'FITEM')->count());
    }

    public function test_the_waste_and_description_lists(): void
    {
        $waste = $this->getJson('/api/v1/wastage-types')->assertOk()->json('data');
        $this->assertCount(8, $waste);
        $this->assertSame(['waste_id', 'waste_name', 'waste_value'], array_keys($waste[0]));
        $this->assertSame('SORAI BERADAI', $waste[0]['waste_name']);
        $this->assertEquals(1.2, $waste[0]['waste_value']);

        $descriptions = $this->getJson('/api/v1/item-descriptions')->assertOk()->json('data');
        $this->assertSame(
            ['B / LET', 'BALLS', 'BANGLE', 'BDL', 'BERADAI', 'DOLER', 'DYE', 'G R', 'KAMBI', 'L R', 'NECKLESS', 'S / BOX', 'STUD'],
            array_column($descriptions, 'description'),
        );

        // Signed out: refused.
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->getJson('/api/v1/item-descriptions')->assertStatus(401);
    }

    public function test_stock_in_uses_the_legacy_purity_and_keeps_its_bill(): void
    {
        // Customer gives 10 g at 92 with 2 % waste: (10 + 0.2) × 92 ÷ 100 = 9.384, as on OUT.
        $this->postJson('/api/v1/stock/in', [
            'given_by' => $this->customer->user_id, 'given_to' => $this->head->user_id,
            'items' => [['item_id' => $this->gold->item_id, 'grams' => 10, 'touch' => 92, 'waste_total' => 2]],
        ])->assertStatus(201);

        $stock = StockInDetail::firstOrFail();
        $this->assertEqualsWithDelta(9.384, (float) $stock->purity, 0.00001);
        $this->assertEqualsWithDelta(92 + 9.384, (float) $this->purityOf($this->head, $this->gold), 0.00001);
        // The bill link was always null before 2026-12-24 (BillingEntry's key is bill_id).
        $this->assertNotNull($stock->bill_id);
        $this->assertTrue(DB::table('billing_entries')->where('bill_id', $stock->bill_id)->where('type', 'IN')->exists());
    }

    public function test_fitem_in_is_a_real_stock_in(): void
    {
        // The customer holds no FITEM: an IN takes nothing from the head, so no availability check.
        $this->postJson('/api/v1/fitems', [
            'type' => 'IN',
            'given_by' => $this->customer->user_id,
            'given_to' => $this->head->user_id,
            'items' => [['item_id' => $this->fitem->item_id, 'grams' => 10, 'touch' => 92, 'mtouch' => 91.7]],
        ])->assertStatus(201);

        $stock = StockInDetail::firstOrFail();
        $this->assertSame('FITEM', $stock->type);
        $this->assertSame('IN', $stock->stock_type);
        $this->assertEqualsWithDelta(9.2, (float) $stock->purity, 0.00001);
        $this->assertEqualsWithDelta(0.03, (float) $stock->waste_value, 0.00001);
        $this->assertEqualsWithDelta(91.7, (float) $stock->mtouch, 0.00001);
        $this->assertNotNull($stock->bill_id);

        $this->assertEqualsWithDelta(30, (float) $this->gramsOf($this->head, $this->fitem), 0.00001);
        $this->assertEqualsWithDelta(18.34 + 9.2, (float) $this->purityOf($this->head, $this->fitem), 0.00001);
        $this->assertEqualsWithDelta(-10, (float) $this->gramsOf($this->customer, $this->fitem), 0.00001);
        $this->assertEqualsWithDelta(110.34 + 9.2, (float) $this->head->fresh()->purity_grand_total, 0.00001);

        $history = DB::table('fitem_histories')->first();
        $this->assertSame('IN', $history->fitem_type);
        $this->assertNull($history->fitem_stock_out_id);
        $this->assertSame($stock->stock_in_detail_id, (int) $history->fitem_stock_in_id);
        $this->assertSame(0, StockDetails::count());
    }

    public function test_auto_entry_uses_the_legacy_purity(): void
    {
        $other = $this->user('zz_so_head_two', Role::where('role', 'HEAD')->value('id'), '9600000003');

        $this->postJson('/api/v1/stock/auto-entry', [
            'type' => 'HEADTOHEAD',
            'from_head1' => $this->head->user_id, 'to_head1' => $other->user_id,
            'head_item_id2' => $this->gold->item_id, 'head_item_id3' => $this->gold->item_id,
            'items' => [['grams' => 10, 'touch' => 92, 'to_touch' => 92, 'type' => 'NORMAL', 'waste_total' => 2, 'to_waste_total' => 2]],
        ])->assertStatus(201);

        $stock = StockDetails::firstOrFail();
        $this->assertEqualsWithDelta(9.384, (float) $stock->purity, 0.00001);
        $this->assertEqualsWithDelta(9.384, (float) $stock->to_purity, 0.00001);
    }

    /**
     * The legacy GMS OUT dialog (2026-12-24): "Stock Not Available", and MTouch
     * Wastage = net × hallmark ÷ MTouch − net, negative when MTouch is above
     * the hallmark. GMS IN takes nothing from the head, so it has no check.
     */
    public function test_gms_out_checks_the_stock_and_takes_a_negative_mtouch_wastage(): void
    {
        $row = ['item_id' => $this->gold->item_id, 'grams' => 60, 'stone' => 0, 'thread' => 0, 'wastage' => 0,
            'hall_mark' => 91.6, 'mtouch' => 92, 'mtouch_wastage' => -0.261];

        $this->postJson('/api/v1/stock/gms-out', $this->out([$row, $row]))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Stock Not Available: GOLD has 100.000 g, 120.000 g asked for.');
        $this->assertSame(0, StockDetails::count());

        $this->postJson('/api/v1/stock/gms-out', $this->out([$row]))->assertStatus(201);
        $gms = \App\Models\GmsHistory::firstOrFail();
        $this->assertEqualsWithDelta(-0.261, (float) $gms->mtouch_wastage, 0.00001);
        // Purity = 60 × 91.6 ÷ 100 = 54.96.
        $this->assertEqualsWithDelta(54.96, (float) $gms->total, 0.00001);
        $this->assertEqualsWithDelta(40, (float) $this->gramsOf($this->head, $this->gold), 0.00001);

        $this->postJson('/api/v1/stock/gms-in', [
            'given_by' => $this->customer->user_id, 'given_to' => $this->head->user_id,
            'items' => [array_merge($row, ['grams' => 500])],
        ])->assertStatus(201);
    }

    /** The legacy Numeric Wastage OUT dialog (2026-12-24): stock check, and the Waste pick is kept. */
    public function test_numeric_wastage_out_checks_the_stock_and_keeps_the_waste_type(): void
    {
        $wasteId = DB::table('wastage_details')->where('waste_name', 'KAMBI')->value('waste_id');
        $row = ['item_id' => $this->gold->item_id, 'grams' => 60, 'touch' => 92, 'no_of_pcs' => 4,
            'waste_id' => $wasteId, 'waste_total' => 0.1];

        $this->postJson('/api/v1/stock/numeric-waste', $this->out([$row, $row]))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Stock Not Available: GOLD has 100.000 g, 120.000 g asked for.');

        $this->postJson('/api/v1/stock/numeric-waste', $this->out([array_merge($row, ['grams' => 10])]))->assertStatus(201);
        $stock = StockDetails::where('type', 'NUMERICWASTE')->firstOrFail();
        $this->assertSame((int) $wasteId, (int) $stock->waste_id);
        // WValue 4 × 0.1 = 0.4; purity (10 + 0.4) × 92 ÷ 100 = 9.568.
        $this->assertEqualsWithDelta(0.4, (float) $stock->waste_value, 0.00001);
        $this->assertEqualsWithDelta(9.568, (float) $stock->purity, 0.00001);
    }

    private function out(array $items): array
    {
        return ['given_by' => $this->head->user_id, 'given_to' => $this->customer->user_id, 'items' => $items];
    }

    private function gramsOf(UserDetail $user, Item $item): ?string
    {
        return UsersItemsMapping::where('user_id', $user->user_id)->where('item_id', $item->item_id)->value('item_grams_total');
    }

    private function purityOf(UserDetail $user, Item $item): ?string
    {
        return UsersItemsMapping::where('user_id', $user->user_id)->where('item_id', $item->item_id)->value('item_purity_total');
    }

    private function hold(UserDetail $user, Item $item, float $grams, float $purity): void
    {
        UsersItemsMapping::create(['user_id' => $user->user_id, 'item_id' => $item->item_id,
            'item_grams_total' => $grams, 'item_purity_total' => $purity, 'is_primary' => 0]);
    }

    private function item(string $name, bool $fitem): Item
    {
        return Item::create([
            'item_name' => $name, 'is_active' => true, 'default_touch' => 92, 'item_touch' => 91.7,
            'is_need_fitem_shown' => $fitem, 'is_barcode' => false, 'is_no_barcode' => true,
        ]);
    }

    private function user(string $userName, int $roleId, string $phone): UserDetail
    {
        return UserDetail::create([
            'name' => $userName, 'user_name' => $userName, 'password_hash' => 'dummy', 'address' => '-',
            'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'remarks' => '-', 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH', 'system_id' => 'SYS_' . $userName,
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'grams_grand_total' => 0, 'purity_grand_total' => 0, 'rak_cash_balance' => 0,
        ]);
    }
}
