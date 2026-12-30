<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * The company group's Retailers page (2026-12-02): the Roles History sheet
 * for the PURCHASE role only, with each retailer's phone and cash balance
 * (rak_cash_balance, cash only), sorted by purity. Heads only in the app;
 * every admin in the console; an admin's special password on every load.
 */
class RetailersReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private UserDetail $head;
    private UserDetail $employee;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin('rt_console');
        $headRole = Role::create(['role' => 'HEAD']);
        $employeeRole = Role::create(['role' => 'EMPLOYEE']);
        $customerRole = Role::create(['role' => 'CUSTOMER']);
        // Matched by name, whatever the case.
        $purchaseRole = Role::create(['role' => 'Purchase']);

        $this->head = $this->makeUser('rt_head', $headRole->id, 'BOTH', 100, 90);
        $this->employee = $this->makeUser('rt_emp', $employeeRole->id, 'BOTH', 50, 40);
        // The legacy screen's retailers.
        $this->makeUser('rt_ajith', $purchaseRole->id, 'PURITY', 0, 3.612, ['phone_no' => '8825791020', 'rak_cash_balance' => 1500.5]);
        $this->makeUser('rt_pintu', $purchaseRole->id, 'PURITY', 0, 3.116);
        $this->makeUser('rt_suyambu', $purchaseRole->id, 'PURITY', 0, 0);
        $this->makeUser('rt_barath', $purchaseRole->id, 'PURITY', 0, -33.544, ['rak_cash_balance' => -200]);
        $this->makeUser('rt_tally', $purchaseRole->id, 'PURITY', 0, -7.724);
        $this->makeUser('rt_poorani', $purchaseRole->id, 'PURITY', 0, -0.006);
        // Most grams but less purity than PINTU: sorted by purity, not grams.
        $this->makeUser('rt_both', $purchaseRole->id, 'BOTH', 500, 1.5, ['rak_cash_balance' => 99.25]);
        // Left out: other roles and deleted retailers.
        $this->makeUser('rt_customer', $customerRole->id, 'PURITY', 0, 77);
        $this->makeUser('rt_gone', $purchaseRole->id, 'PURITY', 0, 999, ['is_delete' => true, 'rak_cash_balance' => 5000]);
    }

    private function makeUser(string $userName, int $roleId, string $category, float $grams, float $purity, array $extra = []): UserDetail
    {
        static $phone = 9740000000;
        $user = UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => (string) ++$phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => $category,
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ]);
        DB::table('user_details')->where('user_id', $user->user_id)
            ->update(array_merge(['grams_grand_total' => $grams, 'purity_grand_total' => $purity], $extra));

        return $user->fresh();
    }

    private function signInAs(UserDetail $user): void
    {
        Passport::actingAs(AuthUser::findOrFail($user->user_id));
    }

    public function test_a_head_sees_the_retailers_split_by_purity_with_phone_and_cash(): void
    {
        $this->signInAs($this->head);

        $data = $this->getJson('/api/v1/stock/reports/retailers', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertSame(['RT_AJITH', 'RT_PINTU', 'RT_BOTH', 'RT_SUYAMBU'], array_column($data['out']['rows'], 'name'));
        $this->assertSame(['RT_BARATH', 'RT_TALLY', 'RT_POORANI'], array_column($data['in']['rows'], 'name'));

        $ajith = $data['out']['rows'][0];
        $this->assertSame('8825791020', $ajith['phone_no']);
        $this->assertSame('3.612', $ajith['purity']);
        $this->assertSame('1500.50', $ajith['cash']);
        $this->assertSame('0.00', $data['out']['rows'][1]['cash']);

        // Each table's cash and purity; TOTAL = OUT + IN.
        $this->assertSame('8.2280', $data['out']['purity']);
        $this->assertSame('1599.75', $data['out']['cash']);
        $this->assertSame('-41.2740', $data['in']['purity']);
        $this->assertSame('-200.00', $data['in']['cash']);
        $this->assertSame('-33.0460', $data['total']['purity']);
        $this->assertSame('1399.75', $data['total']['cash']);
    }

    public function test_the_other_sheets_keep_their_shape_without_cash(): void
    {
        $this->signInAs($this->head);
        // The app's Customers lists only the head's mapped customers (2026-12-23).
        DB::table('head_employee_mappings')->insert(['company_id' => self::COMPANY, 'head_id' => $this->head->user_id, 'employee_id' => UserDetail::where('user_name', 'rt_customer')->value('user_id')]);

        $data = $this->getJson('/api/v1/stock/reports/customers', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertArrayNotHasKey('cash', $data['out']);
        $this->assertArrayNotHasKey('cash', $data['total']);
        $this->assertArrayNotHasKey('phone_no', $data['out']['rows'][0]);
    }

    public function test_every_load_needs_the_special_password(): void
    {
        $this->signInAs($this->head);

        $this->getJson('/api/v1/stock/reports/retailers')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/stock/reports/retailers', $this->withSpecialPassword('wrong-one'))->assertStatus(422);
    }

    public function test_only_a_head_may_open_it_in_the_app(): void
    {
        $this->signInAs($this->employee);

        $this->getJson('/api/v1/stock/reports/retailers', $this->withSpecialPassword())->assertForbidden();
    }

    public function test_the_console_sees_the_same_with_its_own_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/reports/retailers')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $data = $this->getJson('/api/v1/admin/reports/retailers', $this->withSpecialPassword())->assertOk()->json('data');
        $this->assertSame(4, $data['out']['count']);
        $this->assertSame(3, $data['in']['count']);
        $this->assertSame('1399.75', $data['total']['cash']);
    }

    public function test_an_app_token_cannot_open_the_console_report(): void
    {
        $this->signInAs($this->head);

        $this->getJson('/api/v1/admin/reports/retailers', $this->withSpecialPassword())->assertStatus(401);
    }
}
