<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\CashTxnDetail;
use App\Models\Item;
use App\Models\Role;
use App\Models\SystemLog;
use App\Models\UserDetail;
use App\Models\UsersItemsMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * The Dashboard (agreed 2026-12-16): the first menu item in both logins.
 * App: own balance (Head Stocks), today's One Day Action totals, latest
 * actions (a head: everyone's; others: their own). Console: every head,
 * today across all heads, users by role; the special password every load.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private UserDetail $head;
    private UserDetail $otherHead;
    private UserDetail $customer;
    private UserDetail $employee;
    private Item $gold;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['role' => 'CUSTOMER']); // id 1
        Role::create(['role' => 'EMPLOYEE']); // id 2
        Role::create(['role' => 'HEAD']);     // id 3
        Role::create(['role' => 'ADMIN']);    // id 4: never listed

        $this->gold = Item::create([
            'item_name' => 'GOLD', 'is_active' => true, 'default_touch' => 92, 'item_touch' => 92,
            'is_need_fitem_shown' => false, 'is_barcode' => false, 'is_no_barcode' => true,
        ]);

        $this->head = $this->makeUser('zz_dash_head', 3, ['rak_cash_balance' => 1000, 'rak_rtgs_balance' => 250]);
        $this->otherHead = $this->makeUser('zz_dash_head_two', 3, ['rak_cash_balance' => 500]);
        $this->customer = $this->makeUser('zz_dash_customer', 1);
        $this->employee = $this->makeUser('zz_dash_employee', 2, ['is_active' => false]);
        $this->admin = $this->makeAdmin();
    }

    private function makeUser(string $userName, int $roleId, array $extra = []): UserDetail
    {
        $user = UserDetail::create(array_merge([
            'name' => $userName, 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => '-', 'signature' => '-', 'code' => '-',
            'phone_no' => (string) random_int(6000000000, 9999999999),
            'remarks' => '-', 'proff' => '-', 'role_id' => $roleId, 'mailing_name' => $userName,
            'category_name' => 'BOTH', 'system_id' => 'SYS_' . $userName,
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'grams_grand_total' => 1000, 'purity_grand_total' => 920, 'rak_cash_balance' => 0,
        ], $extra));

        UsersItemsMapping::create([
            'user_id' => $user->user_id, 'item_id' => $this->gold->item_id,
            'item_grams_total' => 1000, 'item_purity_total' => 920, 'is_primary' => 1,
        ]);

        return $user;
    }

    private function actAs(UserDetail $user): void
    {
        Passport::actingAs(AuthUser::findOrFail($user->user_id));
    }

    private function entry(UserDetail $from, UserDetail $to, int $grams): array
    {
        return [
            'given_by' => $from->user_id,
            'given_to' => $to->user_id,
            'items' => [['item_id' => $this->gold->item_id, 'grams' => $grams, 'touch' => 92]],
        ];
    }

    private function cash(string $type, UserDetail $from, UserDetail $to, int $amount): void
    {
        CashTxnDetail::create([
            'type' => $type, 'sender_id' => $from->user_id, 'recipient_id' => $to->user_id,
            'amount' => $amount, 'added_by' => $this->head->user_id,
        ]);
    }

    /** Head: 50 g out to the customer, 20 g in from them; the other head: 10 g out. */
    private function seedToday(): void
    {
        $this->actAs($this->head);
        $this->postJson('/api/v1/stock/out', $this->entry($this->head, $this->customer, 50))->assertStatus(201);
        $this->postJson('/api/v1/stock/in', $this->entry($this->customer, $this->head, 20))->assertStatus(201);

        $this->actAs($this->otherHead);
        $this->postJson('/api/v1/stock/out', $this->entry($this->otherHead, $this->customer, 10))->assertStatus(201);

        $this->cash('INCOME', $this->customer, $this->head, 700);
        $this->cash('EXPENSE', $this->head, $this->customer, 300);
        $this->cash('INCOME', $this->customer, $this->otherHead, 100);
    }

    public function test_the_app_dashboard_shows_own_balance_and_todays_one_day_action_totals(): void
    {
        $this->seedToday();
        $this->actAs($this->head);

        $data = $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_head', true)
            ->assertJsonPath('data.date', date('Y-m-d'))
            ->json('data');

        // Head Stocks: 1000 - 50 + 20 = 970 g; 920 - 46 + 18.4 = 892.4 purity.
        $this->assertEquals(970, $data['balance']['totals']['grams']);
        $this->assertEquals(892.4, $data['balance']['totals']['purity']);
        $this->assertSame('GOLD', $data['balance']['items'][0]['item_name']);
        $this->assertEquals(1000, $data['balance']['cash']);
        $this->assertEquals(250, $data['balance']['rtgs']);

        // Only this head's entries: the other head's 10 g and ₹100 are left out.
        $this->assertSame(2, $data['today']['stock']['entries']);
        $this->assertEquals(70, $data['today']['stock']['grams']);
        $this->assertSame(1, $data['today']['stock']['in']['entries']);
        $this->assertEquals(20, $data['today']['stock']['in']['grams']);
        $this->assertEquals(18.4, $data['today']['stock']['in']['purity']);
        $this->assertSame(1, $data['today']['stock']['out']['entries']);
        $this->assertEquals(50, $data['today']['stock']['out']['grams']);
        $this->assertEquals(700, $data['today']['cash']['in']['amount']);
        $this->assertEquals(300, $data['today']['cash']['out']['amount']);
        $this->assertSame(2, $data['today']['cash']['entries']);
    }

    public function test_todays_figures_match_the_one_day_action_report(): void
    {
        $this->seedToday();
        $this->actAs($this->head);

        $today = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.today');
        $report = $this->getJson('/api/v1/report/one-day-action')->assertOk()->json('data');

        $stockRows = collect($report['stock']['records']);
        $cashRows = collect($report['cash']['records']);
        $this->assertSame($report['stock']['total_count'], $today['stock']['entries']);
        $this->assertEqualsWithDelta($stockRows->sum('grams'), $today['stock']['grams'], 0.0005);
        $this->assertEqualsWithDelta($stockRows->sum('purity'), $today['stock']['purity'], 0.0005);
        $this->assertEqualsWithDelta($stockRows->where('stock_type', 'IN')->sum('grams'), $today['stock']['in']['grams'], 0.0005);
        $this->assertSame($report['cash']['total_count'], $today['cash']['entries']);
        $this->assertEqualsWithDelta($cashRows->where('flow', 'IN')->sum('amount'), $today['cash']['in']['amount'], 0.005);
        $this->assertEqualsWithDelta($cashRows->where('flow', 'OUT')->sum('amount'), $today['cash']['out']['amount'], 0.005);
    }

    /**
     * Moves the latest stock entry (Stock Out: stock_details; Stock In:
     * stock_in_details) and the latest cash entry to $daysAgo.
     */
    private function backdateLatest(int $daysAgo, string $table = 'stock_details', string $key = 'stock_id'): void
    {
        $when = now()->subDays($daysAgo)->setTime(11, 0);
        $stockId = DB::table($table)->max($key);
        DB::table($table)->where($key, $stockId)->update(['added_at' => $when]);
        $txnId = DB::table('cash_txn_details')->max('txn_id');
        DB::table('cash_txn_details')->where('txn_id', $txnId)->update(['created_at' => $when]);
    }

    public function test_the_daily_bars_are_each_days_one_day_action_totals_for_the_last_seven_days(): void
    {
        $this->actAs($this->head);
        $this->postJson('/api/v1/stock/out', $this->entry($this->head, $this->customer, 30))->assertStatus(201);
        $this->cash('INCOME', $this->customer, $this->head, 400);
        $this->backdateLatest(2);
        $this->postJson('/api/v1/stock/in', $this->entry($this->customer, $this->head, 15))->assertStatus(201);
        $this->cash('EXPENSE', $this->head, $this->customer, 90);
        $this->backdateLatest(9, 'stock_in_details', 'stock_in_detail_id'); // older than the bars: left out

        $this->actAs($this->head);
        $data = $this->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $trend = collect($data['trend']);

        $this->assertCount(7, $trend);
        $this->assertSame(now()->subDays(6)->format('Y-m-d'), $trend->first()['date']);
        $this->assertSame(date('Y-m-d'), $trend->last()['date']);
        $this->assertEquals($data['today'], $trend->last());

        $twoDaysAgo = $trend->firstWhere('date', now()->subDays(2)->format('Y-m-d'));
        $this->assertSame(1, $twoDaysAgo['stock']['out']['entries']);
        $this->assertEquals(30, $twoDaysAgo['stock']['out']['grams']);
        $this->assertEquals(400, $twoDaysAgo['cash']['in']['amount']);
        $this->assertSame(1, $trend->sum(fn ($d) => $d['stock']['entries']));
        $this->assertSame(1, $trend->sum(fn ($d) => $d['cash']['entries']));

        // The day matches One Day Action for that date.
        $report = $this->getJson('/api/v1/report/one-day-action?from_date=' . $twoDaysAgo['date'])->assertOk()->json('data');
        $this->assertSame($report['stock']['total_count'], $twoDaysAgo['stock']['entries']);
        $this->assertSame($report['cash']['total_count'], $twoDaysAgo['cash']['entries']);
    }

    public function test_the_week_query_gives_each_day_exactly_its_own_one_day_totals(): void
    {
        // Entries spread over the week, both heads, one just before midnight.
        $this->seedToday();
        foreach ([[1, '09:15'], [3, '23:30'], [3, '00:05'], [5, '14:00']] as [$daysAgo, $time]) {
            $this->actAs($this->head);
            $this->postJson('/api/v1/stock/out', $this->entry($this->head, $this->customer, 10 + $daysAgo))->assertStatus(201);
            $this->cash('EXPENSE', $this->head, $this->customer, 100 * $daysAgo);
            $when = now()->subDays($daysAgo)->setTimeFromTimeString($time);
            DB::table('stock_details')->where('stock_id', DB::table('stock_details')->max('stock_id'))->update(['added_at' => $when]);
            DB::table('cash_txn_details')->where('txn_id', DB::table('cash_txn_details')->max('txn_id'))->update(['created_at' => $when]);
        }

        $reports = app(\App\Services\ReportService::class);
        $from = now()->subDays(6)->format('Y-m-d');
        $to = date('Y-m-d');
        foreach ([$this->head->user_id, null] as $headId) {
            $expected = [];
            for ($d = 6; $d >= 0; $d--) {
                $expected[] = $reports->getOneDayTotals($headId, now()->subDays($d)->format('Y-m-d'));
            }
            $this->assertEquals($expected, $reports->getDailyTotals($headId, $from, $to));
        }
        $threeDaysAgo = $reports->getDailyTotals($this->head->user_id, $from, $to)[3];
        $this->assertSame(2, $threeDaysAgo['stock']['out']['entries']);
        $this->assertEquals(600, $threeDaysAgo['cash']['out']['amount']);
    }

    public function test_a_head_sees_everyones_latest_actions_and_others_their_own(): void
    {
        $this->seedToday(); // writes STOCK_OUT / STOCK_IN logs by both heads
        SystemLog::create(['module' => 'ADMIN', 'action' => 'ADMIN_LOGIN', 'admin_id' => $this->admin->id,
            'description' => 'Admin signed in.', 'created_at' => now()]);
        SystemLog::create(['module' => 'CASH', 'action' => 'CASH_IN', 'user_id' => $this->customer->user_id,
            'description' => 'Customer entry.', 'created_at' => now()]);

        $this->actAs($this->head);
        $activity = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.activity');
        $this->assertSame('all', $activity['scope']);
        $actors = collect($activity['rows'])->pluck('actor');
        $this->assertContains('zz_dash_head_two', $actors);   // another head's action
        $this->assertContains($this->admin->name, $actors);   // the admin's
        $this->assertSame('admin', collect($activity['rows'])->firstWhere('action', 'ADMIN_LOGIN')['actor_type']);

        $this->actAs($this->customer);
        $own = $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.is_head', false)
            ->json('data.activity');
        $this->assertSame('own', $own['scope']);
        $this->assertSame(['CASH_IN'], collect($own['rows'])->pluck('action')->all());
    }

    public function test_activity_shows_at_most_the_latest_fifteen(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            SystemLog::create(['module' => 'STOCK', 'action' => "A{$i}", 'user_id' => $this->head->user_id,
                'description' => "entry {$i}", 'created_at' => now()->subMinutes(30 - $i)]);
        }
        $this->actAs($this->head);

        $rows = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.activity.rows');
        $this->assertCount(15, $rows);
        $this->assertSame('A20', $rows[0]['action']);
    }

    public function test_the_app_dashboard_needs_a_sign_in(): void
    {
        $this->getJson('/api/v1/dashboard')->assertStatus(401);
    }

    public function test_the_console_dashboard_needs_the_special_password_every_load(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/dashboard')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/admin/dashboard', $this->withSpecialPassword('wrong'))
            ->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/admin/dashboard', $this->withSpecialPassword())->assertOk();
    }

    public function test_the_console_dashboard_covers_every_head_and_role(): void
    {
        $this->seedToday();
        $this->signInToAdminConsoleAs($this->admin);

        $data = $this->getJson('/api/v1/admin/dashboard', $this->withSpecialPassword())->assertOk()->json('data');

        $heads = collect($data['heads'])->keyBy('name');
        $this->assertSame(['zz_dash_head', 'zz_dash_head_two'], $heads->keys()->all());
        $this->assertEquals(970, $heads['zz_dash_head']['totals']['grams']);
        $this->assertEquals(990, $heads['zz_dash_head_two']['totals']['grams']);
        $this->assertEquals(1960, $data['heads_total']['grams']);
        $this->assertEquals(1500, $data['heads_total']['cash']);

        // Every head's entries today: 50 + 20 + 10 g, ₹700 + ₹100 in, ₹300 out.
        $this->assertSame(3, $data['today']['stock']['entries']);
        $this->assertEquals(80, $data['today']['stock']['grams']);
        $this->assertEquals(800, $data['today']['cash']['in']['amount']);
        $this->assertEquals(300, $data['today']['cash']['out']['amount']);

        $roles = collect($data['users_by_role'])->keyBy('role');
        $this->assertArrayNotHasKey('ADMIN', $roles->all());
        $this->assertSame(['active' => 2, 'inactive' => 0], array_intersect_key($roles['HEAD'], ['active' => 1, 'inactive' => 1]));
        $this->assertSame(['active' => 0, 'inactive' => 1], array_intersect_key($roles['EMPLOYEE'], ['active' => 1, 'inactive' => 1]));

        $this->assertSame('all', $data['activity']['scope']);

        // The pie: both heads' items added together (970 + 990 g; 892.4 + 910.8 purity).
        $this->assertCount(1, $data['items_total']);
        $this->assertSame('GOLD', $data['items_total'][0]['item_name']);
        $this->assertEqualsWithDelta(1960, $data['items_total'][0]['grams'], 0.0005);
        $this->assertEqualsWithDelta(1803.2, $data['items_total'][0]['purity'], 0.0005);

        // The daily bars cover every head: today holds the 3 stock entries.
        $this->assertCount(7, $data['trend']);
        $this->assertSame(3, end($data['trend'])['stock']['entries']);
    }

    public function test_the_console_pie_adds_up_each_item_across_heads_in_orders_no_order(): void
    {
        $silver = Item::create([
            'item_name' => 'SILVER', 'is_active' => true, 'default_touch' => 80, 'item_touch' => 80,
            'is_need_fitem_shown' => false, 'is_barcode' => false, 'is_no_barcode' => true,
        ]);
        $this->gold->update(['order_no' => 5]);
        $silver->update(['order_no' => 2]);
        UsersItemsMapping::create([
            'user_id' => $this->otherHead->user_id, 'item_id' => $silver->item_id,
            'item_grams_total' => 12.3456, 'item_purity_total' => 9.8765, 'is_primary' => 0,
        ]);
        $this->signInToAdminConsoleAs($this->admin);

        $items = $this->getJson('/api/v1/admin/dashboard', $this->withSpecialPassword())->assertOk()->json('data.items_total');

        $this->assertSame(['SILVER', 'GOLD'], array_column($items, 'item_name'));
        $this->assertEquals(12.346, $items[0]['grams']);
        $this->assertEquals(2000, $items[1]['grams']);
        $this->assertEquals(1840, $items[1]['purity']);
    }
}
