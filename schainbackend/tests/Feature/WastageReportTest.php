<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\Item;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * The Wastage Report and the Gold Wastage Report (2026-12-03). The rows are
 * the legacy screens' own: FITEM 273.04 at 94.5 / MTouch 91.7 => wastage
 * 7.645; GOLD 6.464 at 91.7 with 0.04 wastage => wastage purity 0.037.
 * Heads only in the app; every admin in the console; no special password.
 * Closing Stock's Daily Wastage / Daily Gold Wastage read the same totals.
 */
class WastageReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private const DAY = '2026-12-02';

    private UserDetail $mithun;
    private UserDetail $sakthi;
    private UserDetail $employee;
    private Admin $admin;

    /** @var array<string, Item> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin('ws_console');
        $head = Role::create(['role' => 'HEAD']);
        $employee = Role::create(['role' => 'EMPLOYEE']);
        $customer = Role::create(['role' => 'CUSTOMER']);

        $this->mithun = $this->makeUser('ws_mithun', $head->id);
        $this->employee = $this->makeUser('ws_polish', $employee->id);
        $this->sakthi = $this->makeUser('ws_sakthi', $customer->id);

        foreach ([['METAL', false], ['GOLD', false], ['FITEM', true], ['FITEM(75%)', true]] as $i => [$name, $fitem]) {
            $this->items[$name] = Item::create([
                'item_name' => $name, 'is_active' => true, 'default_touch' => 91.7, 'item_touch' => 91.7,
                'order_no' => $i + 1, 'is_need_fitem_shown' => $fitem,
            ]);
        }

        // Wastage Report: the legacy FITEM rows (MTouch rule), newest first.
        $this->stock('FITEM', 'OUT', 273.04, 94.5, 258.0228, self::DAY . ' 14:14:00', ['mtouch' => 91.7]);
        $this->stock('FITEM', 'OUT', 3.21, 94.5, 3.03345, self::DAY . ' 13:25:00', ['mtouch' => 91.7]);
        // An IN with stored wastage grams and no MTouch.
        $this->stockIn('FITEM(75%)', 2, 75, 1.6, self::DAY . ' 09:00:00', ['waste_value' => 0.1]);
        // Left out: no wastage, another day.
        $this->stock('FITEM', 'OUT', 50, 91.7, 45.85, self::DAY . ' 12:00:00');
        $this->stock('FITEM', 'OUT', 10, 94.5, 9.45, '2026-12-01 12:00:00', ['mtouch' => 91.7]);

        // Gold Wastage Report: the legacy GOLD row (purity already holds the wastage).
        $this->stockIn('GOLD', 6.464, 91.7, 5.9643, self::DAY . ' 15:54:00', ['waste_value' => 0.04, 'waste_total' => 0.6188]);
        $this->stock('METAL', 'OUT', 10, 91.6, 9.36, self::DAY . ' 11:00:00', ['waste_value' => 0.2, 'waste_total' => 2]);
        // A Numeric Wastage In: mtouch holds the amount per piece, not an MTouch.
        $this->stockIn('METAL', 1, 92, 0.9568, self::DAY . ' 08:00:00', ['type' => 'NUMERICWASTE', 'waste_value' => 0.04, 'mtouch' => 50]);
        // Left out: GOLD without wastage.
        $this->stockIn('GOLD', 5, 91.7, 4.585, self::DAY . ' 16:00:00');
    }

    private function makeUser(string $userName, int $roleId): UserDetail
    {
        static $phone = 9770000000;

        return UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => (string) ++$phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ]);
    }

    private function stock(string $item, string $side, float $grams, float $touch, float $purity, string $at, array $extra = []): int
    {
        return DB::table('stock_details')->insertGetId(array_merge([
            'company_id' => self::COMPANY,
            'item_id' => $this->items[$item]->item_id, 'given_by' => $this->mithun->user_id, 'given_to' => $this->sakthi->user_id,
            'type' => 'NORMAL', 'entry_type' => 'NORMAL', 'stock_type' => $side,
            'grams' => $grams, 'touch' => $touch, 'purity' => $purity, 'balance' => 0,
            'added_by' => $this->mithun->user_id, 'added_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ], $extra), 'stock_id');
    }

    private function stockIn(string $item, float $grams, float $touch, float $purity, string $at, array $extra = []): int
    {
        return DB::table('stock_in_details')->insertGetId(array_merge([
            'company_id' => self::COMPANY,
            'item_id' => $this->items[$item]->item_id, 'given_by' => $this->sakthi->user_id, 'given_to' => $this->mithun->user_id,
            'type' => 'NORMAL', 'entry_type' => 'NORMAL', 'stock_type' => 'IN',
            'grams' => $grams, 'touch' => $touch, 'purity' => $purity, 'balance' => $grams,
            'added_by' => $this->mithun->user_id, 'added_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ], $extra), 'stock_in_detail_id');
    }

    private function signInAs(UserDetail $user): void
    {
        Passport::actingAs(AuthUser::findOrFail($user->user_id));
    }

    public function test_the_wastage_report_lists_fitem_entries_with_the_mtouch_rule(): void
    {
        $this->signInAs($this->mithun);

        $data = $this->getJson('/api/v1/stock/reports/wastage?from_date=' . self::DAY)->assertOk()->json('data');

        $this->assertSame(self::DAY, $data['to_date']);
        $this->assertSame(2, $data['out']['count']);
        $first = $data['out']['rows'][0];
        $this->assertSame('stock', $first['source']);
        $this->assertSame('FITEM', $first['item_name']);
        $this->assertSame('WS_MITHUN', $first['given_by']);
        $this->assertSame('WS_SAKTHI', $first['given_to']);
        $this->assertSame(['273.040', '94.500', '91.700', '258.023', '7.645', '7.645'],
            [$first['grams'], $first['touch'], $first['mtouch'], $first['purity'], $first['wastage'], $first['wastage_purity']]);
        $this->assertSame('0.090', $data['out']['rows'][1]['wastage']);

        $this->assertSame(['276.250', '261.056', '7.735', '7.735'],
            [$data['out']['grams'], $data['out']['purity'], $data['out']['wastage'], $data['out']['wastage_purity']]);

        // The IN: a Stock In with stored wastage grams, from stock_in_details.
        $this->assertSame(1, $data['in']['count']);
        $this->assertSame('stock_in', $data['in']['rows'][0]['source']);
        $this->assertNull($data['in']['rows'][0]['mtouch']);
        $this->assertSame('0.100', $data['in']['rows'][0]['wastage']);

        // TOTAL = OUT - IN.
        $this->assertSame(['274.250', '259.456', '7.635', '7.635'],
            [$data['total']['grams'], $data['total']['purity'], $data['total']['wastage'], $data['total']['wastage_purity']]);
    }

    public function test_the_item_filter_narrows_it_to_one_fitem_item(): void
    {
        $this->signInAs($this->mithun);

        $data = $this->getJson('/api/v1/stock/reports/wastage?from_date=' . self::DAY . '&item_id=' . $this->items['FITEM(75%)']->item_id)
            ->assertOk()->json('data');
        $this->assertSame(0, $data['out']['count']);
        $this->assertSame(1, $data['in']['count']);

        // A gold item belongs to the other report.
        $this->getJson('/api/v1/stock/reports/wastage?item_id=' . $this->items['GOLD']->item_id)
            ->assertStatus(422)->assertJsonValidationErrors('item_id');
    }

    public function test_the_gold_wastage_report_shows_what_purity_holds(): void
    {
        $this->signInAs($this->mithun);

        $data = $this->getJson('/api/v1/stock/reports/gold-wastage?from_date=' . self::DAY . '&to_date=' . self::DAY . '&item_id=' . $this->items['GOLD']->item_id)
            ->assertOk()->json('data');

        $this->assertSame(0, $data['out']['count']);
        $this->assertSame(1, $data['in']['count']);
        $row = $data['in']['rows'][0];
        $this->assertSame(['6.464', '91.700', null, '5.964', '0.040', '0.037'],
            [$row['grams'], $row['touch'], $row['mtouch'], $row['purity'], $row['wastage'], $row['wastage_purity']]);
        // The legacy summary: TOTAL = 0 - IN.
        $this->assertSame(['-6.464', '-5.964', '-0.040', '-0.037'],
            [$data['total']['grams'], $data['total']['purity'], $data['total']['wastage'], $data['total']['wastage_purity']]);

        // Without an item: every non-FITEM item (METAL's OUT too), never FITEM.
        $all = $this->getJson('/api/v1/stock/reports/gold-wastage?from_date=' . self::DAY)->assertOk()->json('data');
        $this->assertSame(['METAL'], array_column($all['out']['rows'], 'item_name'));
        $numeric = end($all['in']['rows']);
        $this->assertSame(['METAL', null, '0.040', '0.037'], [$numeric['item_name'], $numeric['mtouch'], $numeric['wastage'], $numeric['wastage_purity']]);
        $this->assertSame('0.200', $all['out']['wastage_purity']);
        $this->getJson('/api/v1/stock/reports/gold-wastage?item_id=' . $this->items['FITEM']->item_id)
            ->assertStatus(422)->assertJsonValidationErrors('item_id');
    }

    public function test_dates_default_to_today_and_are_checked(): void
    {
        $this->signInAs($this->mithun);

        $data = $this->getJson('/api/v1/stock/reports/wastage')->assertOk()->json('data');
        $this->assertSame(date('Y-m-d'), $data['from_date']);
        $this->assertSame(date('Y-m-d'), $data['to_date']);

        $this->getJson('/api/v1/stock/reports/wastage?from_date=02-12-2026')->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->getJson('/api/v1/stock/reports/wastage?from_date=2026-12-02&to_date=2026-12-01')
            ->assertStatus(422)->assertJsonValidationErrors('to_date');
    }

    public function test_only_a_head_may_open_them_in_the_app(): void
    {
        $this->signInAs($this->employee);

        $this->getJson('/api/v1/stock/reports/wastage')->assertForbidden();
        $this->getJson('/api/v1/stock/reports/gold-wastage')->assertForbidden();
    }

    public function test_the_console_sees_the_same_without_a_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $data = $this->getJson('/api/v1/admin/reports/wastage?from_date=' . self::DAY)->assertOk()->json('data');
        $this->assertSame('7.635', $data['total']['wastage_purity']);
        $gold = $this->getJson('/api/v1/admin/reports/gold-wastage?from_date=' . self::DAY . '&item_id=' . $this->items['GOLD']->item_id)
            ->assertOk()->json('data');
        $this->assertSame('-0.037', $gold['total']['wastage_purity']);
    }

    public function test_an_app_token_cannot_open_the_console_report(): void
    {
        $this->signInAs($this->mithun);

        $this->getJson('/api/v1/admin/reports/wastage')->assertStatus(401);
    }

    public function test_closing_stock_reads_the_days_wastage_totals(): void
    {
        $this->signInAs($this->mithun);

        $closing = $this->getJson('/api/v1/stock/reports/closing-stock?date=' . self::DAY, $this->withSpecialPassword())
            ->assertOk()->json('data.closing');

        $this->assertSame(['purity' => '7.635', 'grams' => '274.250', 'pending' => false], $closing['daily_wastage']);
        // The GOLD item only, as the Gold Wastage page opens.
        $this->assertSame(['purity' => '-0.037', 'grams' => '-6.464', 'pending' => false], $closing['daily_gold_wastage']);
        $this->assertSame(['7.635', '-0.037', '0.000', '0.000', '0.000'], $closing['answer_terms']);
        $this->assertSame('7.598', $closing['answer_wastage']);
    }
}
