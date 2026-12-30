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
 * Customer FITEM (2026-12-10), a company group page. Out = the OUT entries
 * of the FITEM items given to people with "Customer f-item calculation
 * (out)" on; In = the IN entries given by people with "(in)" on. Totals per
 * person, sorted by grams; TOTAL = OUT - IN; in the app only the signed-in
 * head's own entries (2026-12-23). Heads only in the app; the
 * special password on every load.
 */
class CustomerFitemReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private const DAY = '2026-12-02';

    private Admin $admin;
    private UserDetail $head;
    private UserDetail $employee;
    private UserDetail $lk;
    private UserDetail $sakthi;
    private UserDetail $manoj;

    /** @var array<string, Item> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin('cf_console');
        $headRole = Role::create(['role' => 'HEAD']);
        $employeeRole = Role::create(['role' => 'EMPLOYEE']);
        $customer = Role::create(['role' => 'CUSTOMER']);
        $adminRole = Role::create(['role' => 'ADMIN']);

        $this->head = $this->makeUser('cf_head', $headRole->id);
        $this->employee = $this->makeUser('cf_employee', $employeeRole->id);
        $this->lk = $this->makeUser('cf_lk', $customer->id, out: true);
        $this->sakthi = $this->makeUser('cf_sakthi', $customer->id, out: true, in: true);
        $this->manoj = $this->makeUser('cf_manoj', $customer->id, in: true);
        $noSwitch = $this->makeUser('cf_noswitch', $customer->id);
        $deleted = $this->makeUser('cf_deleted', $customer->id, out: true, extra: ['is_delete' => true]);
        $legacyAdmin = $this->makeUser('cf_admin', $adminRole->id, out: true);

        foreach ([['GOLD', false], ['FITEM', true], ['FITEM(75%)', true]] as $i => [$name, $fitem]) {
            $this->items[$name] = Item::create([
                'item_name' => $name, 'is_active' => true, 'default_touch' => 91.7, 'item_touch' => 91.7,
                'order_no' => $i + 1, 'is_need_fitem_shown' => $fitem,
            ]);
        }

        $at = self::DAY . ' 10:00:00';
        // Out: LK 100 g with MTouch (wastage 100 x (94.5 - 91.7) / 100 = 2.8) and 50 g with stored wastage 1.
        $this->stock('FITEM', 'OUT', $this->head, $this->lk, 100, 94.5, 94.5, $at, ['mtouch' => 91.7]);
        $this->stock('FITEM', 'OUT', $this->head, $this->lk, 50, 80, 40, self::DAY . ' 11:00:00', ['waste_value' => 1]);
        // Out: SAKTHI 200 g without wastage: listed all the same.
        $this->stock('FITEM(75%)', 'OUT', $this->head, $this->sakthi, 200, 75, 150, $at);
        // Left out of Out: MANOJ (in switch only), no switch, deleted, ADMIN role, not a FITEM item.
        foreach ([$this->manoj, $noSwitch, $deleted, $legacyAdmin] as $user) {
            $this->stock('FITEM', 'OUT', $this->head, $user, 10, 90, 9, $at);
        }
        $this->stock('GOLD', 'OUT', $this->head, $this->lk, 70, 91.7, 64.19, $at);

        // In: SAKTHI 20 g (stock_in_details, wastage 0.5), MANOJ 30 g (stock_details IN).
        $this->stockIn('FITEM', $this->sakthi, 20, 90, 18, $at, ['waste_value' => 0.5]);
        $this->stock('FITEM', 'IN', $this->manoj, $this->head, 30, 90, 27, $at);
        // Left out of In: LK has the out switch only.
        $this->stockIn('FITEM', $this->lk, 5, 90, 4.5, $at);

        // The day before: only with an earlier From Date.
        $this->stock('FITEM', 'OUT', $this->head, $this->lk, 5, 90, 4.5, '2026-12-01 10:00:00');
    }

    private function makeUser(string $userName, int $roleId, bool $out = false, bool $in = false, array $extra = []): UserDetail
    {
        static $phone = 9660000000;

        return UserDetail::create(array_merge([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => (string) ++$phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => $out, 'is_customerfitem_cal_in_enabled' => $in,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ], $extra));
    }

    private function stock(string $item, string $side, UserDetail $by, UserDetail $to, float $grams, float $touch, float $purity, string $at, array $extra = []): int
    {
        return DB::table('stock_details')->insertGetId(array_merge([
            'company_id' => self::COMPANY,
            'item_id' => $this->items[$item]->item_id, 'given_by' => $by->user_id, 'given_to' => $to->user_id,
            'type' => 'FITEM', 'entry_type' => 'NORMAL', 'stock_type' => $side,
            'grams' => $grams, 'touch' => $touch, 'purity' => $purity, 'balance' => 0,
            'added_by' => $this->head->user_id, 'added_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ], $extra), 'stock_id');
    }

    private function stockIn(string $item, UserDetail $by, float $grams, float $touch, float $purity, string $at, array $extra = []): int
    {
        return DB::table('stock_in_details')->insertGetId(array_merge([
            'company_id' => self::COMPANY,
            'item_id' => $this->items[$item]->item_id, 'given_by' => $by->user_id, 'given_to' => $this->head->user_id,
            'type' => 'NORMAL', 'entry_type' => 'NORMAL', 'stock_type' => 'IN',
            'grams' => $grams, 'touch' => $touch, 'purity' => $purity, 'balance' => $grams,
            'added_by' => $this->head->user_id, 'added_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ], $extra), 'stock_in_detail_id');
    }

    private function report(string $query = ''): \Illuminate\Testing\TestResponse
    {
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        return $this->getJson('/api/v1/stock/reports/customer-fitem' . $query, $this->withSpecialPassword());
    }

    /** [name, grams, purity, wastage] per row. */
    private function rows(array $section): array
    {
        return array_map(fn ($r) => [$r['name'], $r['grams'], $r['purity'], $r['wastage']], $section['rows']);
    }

    public function test_out_and_in_per_person_sorted_by_grams_with_total_out_minus_in(): void
    {
        $data = $this->report('?from_date=' . self::DAY . '&to_date=' . self::DAY)->assertOk()->json('data');

        $this->assertSame([
            ['CF_SAKTHI', '200.000', '150.000', '0.000'],
            ['CF_LK', '150.000', '134.500', '3.800'],
        ], $this->rows($data['out']));
        $this->assertSame(['350.000', '284.500', '3.800'], [$data['out']['grams'], $data['out']['purity'], $data['out']['wastage']]);

        $this->assertSame([
            ['CF_MANOJ', '30.000', '27.000', '0.000'],
            ['CF_SAKTHI', '20.000', '18.000', '0.500'],
        ], $this->rows($data['in']));
        $this->assertSame(['50.000', '45.000', '0.500'], [$data['in']['grams'], $data['in']['purity'], $data['in']['wastage']]);

        $this->assertSame(['grams' => '300.000', 'purity' => '239.500', 'wastage' => '3.300', 'grams_with_wastage' => '303.300'], $data['total']);
        // The boxes' grams include the wastage, as the legacy screen (agreed 2026-12-23).
        $this->assertSame(['353.800', '50.500'], [$data['out']['grams_with_wastage'], $data['in']['grams_with_wastage']]);
        $this->assertSame(2, $data['out']['rows'][1]['entries']);
    }

    public function test_entries_are_the_rows_behind_the_figures(): void
    {
        $data = $this->report('?from_date=' . self::DAY . '&to_date=' . self::DAY)->assertOk()->json('data');

        $this->assertCount(5, $data['entries']);
        // Newest first: LK's 11:00 entry.
        $first = $data['entries'][0];
        $this->assertSame(['out', $this->lk->user_id, 'CF_LK', 'stock', 'FITEM', '1.000'],
            [$first['side'], $first['user_id'], $first['user_name'], $first['source'], $first['item_name'], $first['wastage']]);
        $sakthiIn = collect($data['entries'])->firstWhere(fn ($e) => $e['side'] === 'in' && $e['user_id'] === $this->sakthi->user_id);
        $this->assertSame('stock_in', $sakthiIn['source']);
    }

    public function test_the_users_and_items_filters_offer_only_whats_listed(): void
    {
        $data = $this->report()->assertOk()->json('data');

        $this->assertSame(['CF_LK', 'CF_MANOJ', 'CF_SAKTHI'], array_column($data['users'], 'name'));
        $this->assertSame([[true, false], [false, true], [true, true]], array_map(fn ($u) => [$u['out'], $u['in']], $data['users']));
        $this->assertSame(['FITEM', 'FITEM(75%)'], array_column($data['items'], 'item_name'));
    }

    public function test_filters_narrow_by_item_users_and_dates(): void
    {
        $day = '&from_date=' . self::DAY . '&to_date=' . self::DAY;

        $one = $this->report('?user_ids[]=' . $this->sakthi->user_id . $day)->json('data');
        $this->assertSame(['CF_SAKTHI'], array_column($one['out']['rows'], 'name'));
        $this->assertSame(['CF_SAKTHI'], array_column($one['in']['rows'], 'name'));

        $item = $this->report('?item_ids[]=' . $this->items['FITEM(75%)']->item_id . $day)->json('data');
        $this->assertSame(['CF_SAKTHI'], array_column($item['out']['rows'], 'name'));
        $this->assertSame(0, $item['in']['count']);
        $this->assertSame([$this->items['FITEM(75%)']->item_id], $item['item_ids']);

        // Several items at once (2026-12-23).
        $both = $this->report('?item_ids[]=' . $this->items['FITEM']->item_id . '&item_ids[]=' . $this->items['FITEM(75%)']->item_id . $day)->json('data');
        $this->assertSame(['CF_SAKTHI', 'CF_LK'], array_column($both['out']['rows'], 'name'));

        // An empty From Date starts from the first entry: the day before counts.
        $all = $this->report('?to_date=' . self::DAY)->json('data');
        $this->assertNull($all['from_date']);
        $this->assertSame('155.000', collect($all['out']['rows'])->firstWhere('name', 'CF_LK')['grams']);
    }

    public function test_a_head_sees_only_its_own_entries_and_the_console_every_heads(): void
    {
        $other = $this->makeUser('cf_head2', (int) $this->head->role_id);
        $at = self::DAY . ' 12:00:00';
        $this->stock('FITEM', 'OUT', $other, $this->lk, 40, 90, 36, $at);
        $this->stock('FITEM', 'IN', $this->manoj, $other, 7, 90, 6.3, $at);
        $day = '?from_date=' . self::DAY . '&to_date=' . self::DAY;

        // Picking the user doesn't bring the other head's entries in.
        foreach ([$day, $day . '&user_ids[]=' . $this->lk->user_id] as $query) {
            $mine = $this->report($query)->assertOk()->json('data');
            $this->assertSame('150.000', collect($mine['out']['rows'])->firstWhere('name', 'CF_LK')['grams']);
        }

        Passport::actingAs(AuthUser::findOrFail($other->user_id));
        $theirs = $this->getJson('/api/v1/stock/reports/customer-fitem' . $day, $this->withSpecialPassword())->assertOk()->json('data');
        $this->assertSame([['CF_LK', '40.000', '36.000', '0.000']], $this->rows($theirs['out']));
        $this->assertSame([['CF_MANOJ', '7.000', '6.300', '0.000']], $this->rows($theirs['in']));
        $this->assertCount(2, $theirs['entries']);

        $this->signInToAdminConsoleAs($this->admin);
        $all = $this->getJson('/api/v1/admin/reports/customer-fitem' . $day, $this->withSpecialPassword())->assertOk()->json('data');
        $this->assertSame('190.000', collect($all['out']['rows'])->firstWhere('name', 'CF_LK')['grams']);
        $this->assertSame('57.000', $all['in']['grams']);
    }

    public function test_bad_filters_are_validation_errors(): void
    {
        $this->report('?item_ids[]=' . $this->items['GOLD']->item_id)->assertStatus(422)->assertJsonValidationErrors('item_ids');
        $this->report('?item_ids[]=999999')->assertStatus(422)->assertJsonValidationErrors('item_ids.0');
        $this->report('?from_date=2026-12-02&to_date=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('to_date');
        $this->report('?from_date=02-12-2026')->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->report('?user_ids[]=abc')->assertStatus(422)->assertJsonValidationErrors('user_ids.0');
    }

    public function test_every_load_needs_the_special_password_and_heads_only(): void
    {
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
        $this->getJson('/api/v1/stock/reports/customer-fitem')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/stock/reports/customer-fitem', $this->withSpecialPassword('wrong-one'))->assertStatus(422);

        Passport::actingAs(AuthUser::findOrFail($this->employee->user_id));
        $this->getJson('/api/v1/stock/reports/customer-fitem', $this->withSpecialPassword())->assertForbidden();
    }

    public function test_the_console_sees_the_same_with_its_own_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/reports/customer-fitem')->assertStatus(422);
        $data = $this->getJson('/api/v1/admin/reports/customer-fitem?from_date=' . self::DAY . '&to_date=' . self::DAY, $this->withSpecialPassword())
            ->assertOk()->json('data');
        $this->assertSame(['grams' => '300.000', 'purity' => '239.500', 'wastage' => '3.300', 'grams_with_wastage' => '303.300'], $data['total']);
    }

    public function test_the_wastage_report_is_unchanged(): void
    {
        // Its rows still need wastage: only LK's two OUT entries and SAKTHI's IN carry any.
        $data = $this->report()->assertOk();
        $wastage = $this->getJson('/api/v1/stock/reports/wastage?from_date=' . self::DAY)->assertOk()->json('data');
        $this->assertSame(2, $wastage['out']['count']);
        $this->assertSame(1, $wastage['in']['count']);
    }
}
