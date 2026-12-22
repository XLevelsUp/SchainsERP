<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\BillingEntry;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockDetails;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Consolidated Reports as on the legacy screen (2026-12-22): several items
 * at once, and each entry's pieces, item remarks and the party's opening /
 * closing purity balance.
 */
class ConsolidatedReportTest extends TestCase
{
    use RefreshDatabase;

    private int $head;
    private int $customer;
    /** @var array<string, int> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->head = $this->makeUser('cr_head', 'HEAD', '9600000201');
        $this->customer = $this->makeUser('cr_customer', 'CUSTOMER', '9600000202');
        foreach (['METAL', 'GOLD', 'RING'] as $name) {
            $this->items[$name] = Item::create(['item_name' => $name])->item_id;
        }
        Passport::actingAs(AuthUser::findOrFail($this->head));
    }

    private function makeUser(string $userName, string $role, string $phone): int
    {
        return UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => Hash::make('pass-1234'),
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => Role::firstOrCreate(['role' => $role])->id, 'mailing_name' => $userName,
            'category_name' => 'BOTH', 'system_id' => 'SYS_' . $userName,
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ])->user_id;
    }

    private function entry(string $item, array $attributes = []): StockDetails
    {
        return StockDetails::create($attributes + [
            'item_id' => $this->items[$item], 'given_by' => $this->customer, 'given_to' => $this->head,
            'type' => 'NORMAL', 'entry_type' => 'NORMAL', 'stock_type' => 'IN',
            'grams' => 50, 'touch' => 100, 'purity' => 50, 'balance' => 50,
            'added_by' => $this->head, 'added_at' => now(),
        ]);
    }

    private function snapshot(string $byOb, string $byCb, string $toOb, string $toCb): array
    {
        $side = fn (string $ob, string $cb) => [
            'ob' => ['user_details' => ['purity_grand_total' => $ob]],
            'cb' => ['user_details' => ['purity_grand_total' => $cb]],
        ];

        return ['given_by_details' => $side($byOb, $byCb), 'given_to_details' => $side($toOb, $toCb)];
    }

    private function report(string $query = ''): array
    {
        return $this->getJson("/api/v1/stock/reports/consolidated?{$query}")->assertOk()->json('data');
    }

    public function test_several_items_can_be_picked(): void
    {
        foreach (['METAL', 'GOLD', 'RING'] as $item) {
            $this->entry($item);
        }

        $this->assertCount(3, $this->report()['in_details']['records']);
        $two = $this->report("item_id[]={$this->items['METAL']}&item_id[]={$this->items['RING']}");
        $this->assertEqualsCanonicalizing(['METAL', 'RING'], array_column($two['in_details']['records'], 'item_name'));
        $this->assertEqualsWithDelta(100, $two['summary']['in']['grams'], 0.001);
        // A single id still works.
        $this->assertCount(1, $this->report("item_id={$this->items['GOLD']}")['in_details']['records']);
    }

    public function test_an_entry_carries_its_pieces_item_remarks_and_the_partys_balance(): void
    {
        $this->entry('METAL', [
            'no_of_pcs' => 4, 'item_remarks' => 'NEW INVEST',
            'obcb_details' => $this->snapshot('-250.01', '-300.01', '1000', '1050'),
        ]);

        // No user chosen: whoever dealt with the head.
        $row = $this->report()['in_details']['records'][0];
        $this->assertEquals(4, $row['no_of_pcs']);
        $this->assertSame('NEW INVEST', $row['item_remarks']);
        $this->assertEquals([-250.01, -300.01], [$row['ob_purity'], $row['cb_purity']]);

        $row = $this->report("user_id={$this->customer}")['in_details']['records'][0];
        $this->assertEquals([-250.01, -300.01], [$row['ob_purity'], $row['cb_purity']]);

        $row = $this->report("user_id={$this->head}")['in_details']['records'][0];
        $this->assertEquals([1000, 1050], [$row['ob_purity'], $row['cb_purity']]);
    }

    public function test_an_entry_to_oneself_reads_zero_until_that_user_is_chosen(): void
    {
        $this->entry('METAL', [
            'given_by' => $this->head, 'given_to' => $this->head,
            'obcb_details' => ['given_by_details' => $this->snapshot('80', '80', '0', '0')['given_by_details']],
        ]);

        $row = $this->report()['in_details']['records'][0];
        $this->assertEquals([0, 0], [$row['ob_purity'], $row['cb_purity']]);
        $row = $this->report("user_id={$this->head}")['in_details']['records'][0];
        $this->assertEquals([80, 80], [$row['ob_purity'], $row['cb_purity']]);
    }

    public function test_a_gold_cash_entry_takes_its_balance_from_the_bill(): void
    {
        $bill = BillingEntry::create([
            'type' => 'IN', 'head_id' => $this->head, 'user_id' => $this->customer,
            'ob_purity' => 5, 'ob_grams' => 5, 'cb_purity' => 1.5, 'cb_grams' => 1.5,
            'from_ob_purity' => 100, 'from_ob_grams' => 100, 'from_cb_purity' => 103.5, 'from_cb_grams' => 103.5,
            'added_at' => now(),
        ]);
        $this->entry('GOLD', ['entry_type' => 'CashToGold', 'bill_id' => $bill->bill_id]);
        $this->entry('METAL'); // neither snapshot nor bill

        $rows = collect($this->report()['in_details']['records'])->keyBy('item_name');
        $this->assertEquals([5, 1.5], [$rows['GOLD']['ob_purity'], $rows['GOLD']['cb_purity']]);
        $this->assertNull($rows['METAL']['ob_purity']);
        $this->assertNull($rows['METAL']['cb_purity']);

        $rows = collect($this->report("user_id={$this->head}")['in_details']['records'])->keyBy('item_name');
        $this->assertEquals([100, 103.5], [$rows['GOLD']['ob_purity'], $rows['GOLD']['cb_purity']]);
    }
}
