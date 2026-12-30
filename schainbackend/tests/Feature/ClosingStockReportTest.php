<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\CompleteHistory;
use App\Models\Item;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Closing Stock (2026-12-02), a company group page. The Head Wise figures
 * are the legacy screen's own (Grand Total 616.322), the Closing Stock
 * section its formula ((100 + 7531) / 13000 => 0.587). Heads only in the
 * app; an admin's special password on every request, settings included.
 */
class ClosingStockReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private const DAY = '2026-12-02';

    private UserDetail $ramesh;
    private UserDetail $mithun;
    private UserDetail $sathish;
    private UserDetail $employee;
    private Admin $admin;

    /** @var array<string, Item> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin('cs_console');
        $head = Role::create(['role' => 'HEAD']);
        $employee = Role::create(['role' => 'EMPLOYEE']);
        $customer = Role::create(['role' => 'CUSTOMER']);
        $salary = Role::create(['role' => 'SALARY']);
        Role::create(['role' => 'ADMIN']);
        Role::create(['role' => 'INVEST']);

        $this->ramesh = $this->makeUser('cs_ramesh', $head->id, ['rak_cash_balance' => 63735, 'purity_grand_total' => 372.713]);
        $this->mithun = $this->makeUser('cs_mithun', $head->id);
        $this->sathish = $this->makeUser('cs_sathish', $head->id);
        $this->employee = $this->makeUser('cs_polish', $employee->id, ['purity_grand_total' => 411.484]);
        $this->makeUser('cs_retailer', $customer->id, ['purity_grand_total' => -319.749, 'category_name' => 'PURITY']);
        $this->makeUser('cs_salary', $salary->id, [
            'rak_cash_balance' => 40807.03, 'category_name' => 'GRAMS', 'grams_grand_total' => 5, 'purity_grand_total' => 99,
            'is_salary_person' => true, 'per_day_salary' => 7531,
        ]);
        // Deleted and switched-off salary people count nowhere.
        $this->makeUser('cs_gone', $salary->id, ['rak_cash_balance' => 999, 'is_delete' => true, 'is_salary_person' => true, 'per_day_salary' => 500]);
        $this->makeUser('cs_off', $employee->id, ['is_active' => false, 'is_salary_person' => true, 'per_day_salary' => 300]);

        // The legacy Item Settings, in the legacy order.
        foreach ([['METAL', 100], ['GOLD', 100], ['STONE', 0.001], ['FITEM(75%)', 75], ['FITEM', 91.7], ['FITEM(H MADE)', 91.7], ['ENAMAL', 0.001]] as $i => [$name, $touch]) {
            $this->items[$name] = Item::create([
                'item_name' => $name, 'is_active' => true, 'default_touch' => 91.7, 'item_touch' => 91.7,
                'order_no' => $i + 1, 'closing_stock_touch' => $touch,
            ]);
        }

        // The legacy Head Wise cells (a missing one is NIL).
        $this->holdings($this->ramesh, ['METAL' => 0.916, 'GOLD' => -0.0001, 'STONE' => 43.138, 'FITEM' => 10.04, 'FITEM(H MADE)' => 0]);
        $this->holdings($this->mithun, ['METAL' => 98.564, 'GOLD' => 0.128, 'STONE' => 36.43, 'FITEM(75%)' => 0, 'FITEM' => 266.997, 'FITEM(H MADE)' => 0, 'ENAMAL' => 9.025]);
        $this->holdings($this->sathish, ['METAL' => 0, 'GOLD' => 132.102, 'STONE' => 2.629, 'FITEM(75%)' => 174.09, 'FITEM' => 0]);

        $this->expense(100, self::DAY . ' 10:49:00');
        $this->expense(250, '2026-12-01 18:00:00');
        $this->cash('INCOME', 5000, self::DAY . ' 11:00:00');
    }

    private function makeUser(string $userName, int $roleId, array $extra = []): UserDetail
    {
        static $phone = 9760000000;

        return UserDetail::create(array_merge([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => (string) ++$phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ], $extra));
    }

    private function holdings(UserDetail $user, array $grams): void
    {
        foreach ($grams as $name => $value) {
            DB::table('users_items_mappings')->insert([
                'company_id' => self::COMPANY,
                'user_id' => $user->user_id, 'item_id' => $this->items[$name]->item_id,
                'item_grams_total' => $value, 'item_purity_total' => 0, 'added_at' => now(), 'is_primary' => false,
            ]);
        }
    }

    private function expense(float $amount, string $at): void
    {
        $this->cash('EXPENSE', $amount, $at);
    }

    private function cash(string $type, float $amount, string $at): void
    {
        $id = $this->ramesh->user_id;
        DB::table('cash_txn_details')->insert([
            'company_id' => self::COMPANY,
            'type' => $type, 'amount' => $amount, 'sender_id' => $id, 'recipient_id' => $id, 'added_by' => $id,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function setRate(string $value): void
    {
        DB::table('system_settings')->insert([
            'company_id' => self::COMPANY,
            'setting_key' => 'per_gram_price', 'setting_value' => json_encode($value), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function signInAs(UserDetail $user): void
    {
        Passport::actingAs(AuthUser::findOrFail($user->user_id));
    }

    private function report(string $query = '?date=' . self::DAY): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/v1/stock/reports/closing-stock' . $query, $this->withSpecialPassword());
    }

    public function test_the_head_wise_report_matches_the_legacy_screen(): void
    {
        $this->signInAs($this->ramesh);

        $head = $this->report()->assertOk()->json('data.head_wise');

        $this->assertSame(['METAL', 'GOLD', 'STONE', 'FITEM(75%)', 'FITEM', 'FITEM(H MADE)', 'ENAMAL'], array_column($head['items'], 'item_name'));
        $this->assertSame(['CS_RAMESH', 'CS_MITHUN', 'CS_SATHISH'], array_column($head['heads'], 'name'));

        // NIL (null) where the head doesn't have the item; a tiny negative keeps its sign.
        $this->assertSame(['0.916', '-0.000', '43.138', null, '10.040', '0.000', null], array_column($head['heads'][0]['cells'], 'grams'));
        $this->assertSame(['10.123', '343.528', '262.670'], array_column($head['heads'], 'total'));

        $this->assertSame(['99.480', '132.230', '82.197', '174.090', '277.037', '0.000', '9.025'], array_column($head['items'], 'total'));
        $this->assertSame(['100.000', '100.000', '0.001', '75.000', '91.700', '91.700', '0.001'], array_column($head['items'], 'touch'));
        $this->assertSame(['99.480', '132.230', '0.001', '130.568', '254.043', '0.000', '0.000'], array_column($head['items'], 'answer'));
        $this->assertSame('616.322', $head['grand_total']);
    }

    public function test_an_item_never_set_counts_at_zero_and_one_no_head_has_is_nil(): void
    {
        $this->items['METAL']->update(['closing_stock_touch' => null]);
        Item::create(['item_name' => 'CHAIN', 'is_active' => true, 'default_touch' => 91.6, 'item_touch' => 91.6, 'order_no' => 8]);
        Item::create(['item_name' => 'OLD', 'is_active' => false, 'default_touch' => 91.6, 'item_touch' => 91.6, 'order_no' => 9]);
        $this->signInAs($this->ramesh);

        $head = $this->report()->json('data.head_wise');

        $metal = $head['items'][0];
        $this->assertSame([null, '99.480', '0.000'], [$metal['touch'], $metal['total'], $metal['answer']]);
        $this->assertSame('9.207', $head['heads'][0]['total']);
        $this->assertSame(['item_id' => Item::where('item_name', 'CHAIN')->value('item_id'), 'item_name' => 'CHAIN', 'touch' => null, 'total' => null, 'answer' => null], end($head['items']));
        $this->assertNotContains('OLD', array_column($head['items'], 'item_name'));
        $this->assertSame('516.842', $head['grand_total']);
    }

    public function test_the_closing_stock_section_and_comparison_follow_the_legacy_formula(): void
    {
        $this->setRate('13000');
        CompleteHistory::create(['user_id' => $this->employee->user_id, 'closing_grams' => 1, 'closing_purity' => 0.25, 'added_at' => self::DAY . ' 15:00:00']);
        CompleteHistory::create(['user_id' => $this->employee->user_id, 'closing_grams' => 1, 'closing_purity' => 9, 'added_at' => '2026-12-03 00:00:00']);
        $this->signInAs($this->ramesh);

        $data = $this->report()->assertOk()->json('data');

        $this->assertSame(self::DAY, $data['date']);
        $this->assertSame('13000.00', $data['per_gram_price']);
        $closing = $data['closing'];
        $this->assertSame('100.00', $closing['per_day_expense']);
        $this->assertSame('7531.00', $closing['per_day_salary']);
        $this->assertSame('0.250', $closing['complete_history_purity']);
        $this->assertSame('0.587', $closing['cash_purity']);
        $this->assertSame('0.837', $closing['total']);
        // No wastage entries here (WastageReportTest covers them); stone and
        // the fifth term are pending (0): Answer = 0 - Total.
        $this->assertSame(['purity' => '0.000', 'grams' => '0.000', 'pending' => false], $closing['daily_wastage']);
        $this->assertTrue($closing['stone_stock']['pending']);
        $this->assertSame('-0.837', $closing['answer']);
        $this->assertSame('0.000', $closing['prev_day_stock']);
        $this->assertSame('-0.837', $closing['closing_stock']);

        // Role Wise Cash: BANK, then HEAD, EMPLOYEE, CUSTOMER, the rest by id; no ADMIN.
        $cash = $data['role_cash'];
        $this->assertSame(['BANK', 'HEAD', 'EMPLOYEE', 'CUSTOMER', 'SALARY', 'INVEST'], array_column($cash['rows'], 'label'));
        $this->assertSame(['0.00', '63735.00', '0.00', '0.00', '40807.03', null], array_column($cash['rows'], 'total'));
        $this->assertSame('104542.03', $cash['total']);
        $this->assertSame('8.042', $cash['answer']);

        // Role Wise Gold: purity totals; no SALARY (nor ADMIN); INVEST has no users (NIL).
        $gold = $data['role_gold'];
        $this->assertSame(['HEAD', 'EMPLOYEE', 'CUSTOMER', 'INVEST'], array_column($gold['rows'], 'label'));
        $this->assertSame(['372.713', '411.484', '-319.749', null], array_column($gold['rows'], 'total'));
        $this->assertSame('464.448', $gold['total']);

        $this->assertSame(
            ['role_cash' => '8.042', 'role_gold' => '464.448', 'actual' => '472.490', 'difference' => '473.327', 'status' => 'excess'],
            $data['comparison'],
        );
    }

    public function test_per_day_expense_counts_auto_entry_the_heads_petty_expense(): void
    {
        $this->setRate('13000');
        $this->cash('AUTO_ENTRY', 40, self::DAY . ' 12:00:00');
        $this->signInAs($this->ramesh);

        // 100 (Pay) + 40 (Auto Entry); the INCOME of the day still counts nowhere.
        $this->assertSame('140.00', $this->report()->assertOk()->json('data.closing.per_day_expense'));
    }

    public function test_without_a_per_gram_price_the_rupee_figures_are_blank(): void
    {
        $this->signInAs($this->ramesh);

        $data = $this->report()->json('data');

        $this->assertNull($data['per_gram_price']);
        $this->assertNull($data['closing']['total']);
        $this->assertNull($data['closing']['closing_stock']);
        $this->assertNull($data['role_cash']['answer']);
        $this->assertNull($data['comparison']['actual']);
        $this->assertNull($data['comparison']['status']);
        $this->assertSame('616.322', $data['head_wise']['grand_total']);
    }

    public function test_the_per_gram_price_is_saved_and_logged_and_answers_with_the_report(): void
    {
        $this->signInAs($this->ramesh);

        $data = $this->putJson('/api/v1/stock/reports/closing-stock/per-gram-price', ['date' => self::DAY, 'per_gram_price' => 13000], $this->withSpecialPassword())
            ->assertOk()->json('data');
        $this->assertSame('13000.00', $data['per_gram_price']);
        $this->assertSame('0.587', $data['closing']['cash_purity']);

        $this->putJson('/api/v1/stock/reports/closing-stock/per-gram-price', ['per_gram_price' => '12500.5'], $this->withSpecialPassword())->assertOk();
        $this->assertSame('"12500.50"', DB::table('system_settings')->where('setting_key', 'per_gram_price')->value('setting_value'));
        $this->assertSame(1, DB::table('system_settings')->where('setting_key', 'per_gram_price')->count());
        $this->assertSame(2, DB::table('system_logs')->where('action', 'CLOSING_STOCK_RATE_UPDATE')->where('user_id', $this->ramesh->user_id)->count());

        foreach ([0, -5, 'abc', '1.234', null] as $bad) {
            $this->putJson('/api/v1/stock/reports/closing-stock/per-gram-price', ['per_gram_price' => $bad], $this->withSpecialPassword())
                ->assertStatus(422)->assertJsonValidationErrors('per_gram_price');
        }
    }

    public function test_item_settings_are_saved_and_unset_with_empty(): void
    {
        $this->signInAs($this->ramesh);
        $metal = $this->items['METAL']->item_id;
        $stone = $this->items['STONE']->item_id;

        $data = $this->putJson('/api/v1/stock/reports/closing-stock/item-settings', [
            'date' => self::DAY,
            'items' => [['item_id' => $metal, 'touch' => null], ['item_id' => $stone, 'touch' => '50.125']],
        ], $this->withSpecialPassword())->assertOk()->json('data.head_wise');

        $this->assertNull($data['items'][0]['touch']);
        $this->assertSame('50.125', $data['items'][2]['touch']);
        $this->assertNull(Item::find($metal)->closing_stock_touch);
        $this->assertSame(1, DB::table('system_logs')->where('action', 'CLOSING_STOCK_ITEM_SETTINGS')->count());

        $put = fn (array $items) => $this->putJson('/api/v1/stock/reports/closing-stock/item-settings', ['items' => $items], $this->withSpecialPassword());
        $put([['item_id' => $stone, 'touch' => 100.5]])->assertStatus(422)->assertJsonValidationErrors('items.0.touch');
        $put([['item_id' => $stone, 'touch' => -1]])->assertStatus(422);
        $put([['item_id' => $stone, 'touch' => '1.2345']])->assertStatus(422);
        $put([['item_id' => 999999, 'touch' => 1]])->assertStatus(422)->assertJsonValidationErrors('items.0.item_id');
        $put([['item_id' => $stone, 'touch' => 1], ['item_id' => $stone, 'touch' => 2]])->assertStatus(422);
        $put([])->assertStatus(422)->assertJsonValidationErrors('items');
    }

    public function test_every_request_needs_the_special_password_and_heads_only(): void
    {
        $this->signInAs($this->ramesh);
        $this->getJson('/api/v1/stock/reports/closing-stock')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/stock/reports/closing-stock', $this->withSpecialPassword('wrong-one'))->assertStatus(422);
        $this->putJson('/api/v1/stock/reports/closing-stock/per-gram-price', ['per_gram_price' => 1])->assertStatus(422);
        $this->assertFalse(DB::table('system_settings')->where('setting_key', 'per_gram_price')->exists());
        $this->report('?date=02-12-2026')->assertStatus(422)->assertJsonValidationErrors('date');

        $this->signInAs($this->employee);
        $this->report()->assertForbidden();
        $this->putJson('/api/v1/stock/reports/closing-stock/item-settings', ['items' => [['item_id' => $this->items['GOLD']->item_id, 'touch' => 1]]], $this->withSpecialPassword())
            ->assertForbidden();
    }

    public function test_the_console_sees_and_changes_the_same_with_its_own_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/reports/closing-stock')->assertStatus(422);
        $this->assertSame('616.322', $this->getJson('/api/v1/admin/reports/closing-stock?date=' . self::DAY, $this->withSpecialPassword())
            ->assertOk()->json('data.head_wise.grand_total'));

        $this->putJson('/api/v1/admin/reports/closing-stock/per-gram-price', ['per_gram_price' => 13000], $this->withSpecialPassword())
            ->assertOk()->assertJsonPath('data.per_gram_price', '13000.00');
        $this->putJson('/api/v1/admin/reports/closing-stock/item-settings', ['items' => [['item_id' => $this->items['GOLD']->item_id, 'touch' => 50]]], $this->withSpecialPassword())
            ->assertOk();

        $this->assertSame(1, DB::table('system_logs')->where('action', 'CLOSING_STOCK_RATE_UPDATE')->where('admin_id', $this->admin->id)->count());
        $this->assertSame(1, DB::table('system_logs')->where('action', 'CLOSING_STOCK_ITEM_SETTINGS')->where('admin_id', $this->admin->id)->count());
    }

    public function test_system_settings_cannot_change_the_per_gram_price(): void
    {
        $this->setRate('13000');
        $this->ramesh->update(['password_hash' => \Illuminate\Support\Facades\Hash::make('pass-1234')]);
        $this->signInAs($this->ramesh);

        $this->putJson('/api/v1/settings/per_gram_price', ['setting_value' => ['1']])->assertStatus(422);
        $this->deleteJson('/api/v1/settings/per_gram_price', ['current_password' => 'pass-1234'])->assertStatus(422);
        $this->assertSame('"13000"', DB::table('system_settings')->where('setting_key', 'per_gram_price')->value('setting_value'));
    }
}
