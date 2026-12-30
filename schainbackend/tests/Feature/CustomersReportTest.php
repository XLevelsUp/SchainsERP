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
 * The company group's Customers page (2026-12-02): the Roles History sheet
 * for the CUSTOMER role only, plus Order Wgt / Pcs. (the user's stored
 * order totals), active or not; in the app only the head's mapped customers
 * (2026-12-23). Heads only in the app; every admin in the console; an
 * admin's special password on every load.
 */
class CustomersReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private UserDetail $head;
    private UserDetail $employee;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin('cu_console');
        $headRole = Role::create(['role' => 'HEAD']);
        $employeeRole = Role::create(['role' => 'EMPLOYEE']);
        // Matched by name, whatever the case.
        $customerRole = Role::create(['role' => 'Customer']);
        $purchaseRole = Role::create(['role' => 'PURCHASE']);

        $this->head = $this->makeUser('cu_head', $headRole->id, 'BOTH', 100, 90);
        $this->employee = $this->makeUser('cu_emp', $employeeRole->id, 'BOTH', 50, 40);
        // The legacy screen's customers (PURITY: no grams).
        $this->makeUser('cu_retailer', $customerRole->id, 'PURITY', 0, 6.722, ['order_grand_total' => 12.5, 'order_grand_no_of_pcs' => 3]);
        $this->makeUser('cu_manoj', $customerRole->id, 'PURITY', 0, 1.007);
        // A switched-off customer is still listed.
        $this->makeUser('cu_karthik', $customerRole->id, 'PURITY', 0, 0, ['is_active' => false]);
        $this->makeUser('cu_sakthi', $customerRole->id, 'PURITY', 0, -434.6, ['order_grand_total' => 2.25, 'order_grand_no_of_pcs' => 1]);
        $this->makeUser('cu_gopi', $customerRole->id, 'PURITY', 0, -0.006);
        // Left out: other roles and deleted customers.
        $this->makeUser('cu_buyer', $purchaseRole->id, 'PURITY', 0, -300);
        $this->makeUser('cu_gone', $customerRole->id, 'PURITY', 0, 999, ['is_delete' => true]);

        // The app lists only the head's mapped customers (2026-12-23).
        foreach (UserDetail::where('role_id', $customerRole->id)->pluck('user_id') as $id) {
            $this->mapTo($this->head, $id);
        }
        // Left out of the app: a customer mapped to nobody.
        $this->makeUser('cu_unmapped', $customerRole->id, 'PURITY', 0, 55);
    }

    private function mapTo(UserDetail $head, int $userId): void
    {
        DB::table('head_employee_mappings')->insert(['company_id' => self::COMPANY, 'head_id' => $head->user_id, 'employee_id' => $userId]);
    }

    private function makeUser(string $userName, int $roleId, string $category, float $grams, float $purity, array $extra = []): UserDetail
    {
        static $phone = 9730000000;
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

    public function test_a_head_sees_the_customers_split_out_and_in_with_order_totals(): void
    {
        $this->signInAs($this->head);

        $data = $this->getJson('/api/v1/stock/reports/customers', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertSame(['CU_RETAILER', 'CU_MANOJ', 'CU_KARTHIK'], array_column($data['out']['rows'], 'name'));
        $this->assertSame(['CU_SAKTHI', 'CU_GOPI'], array_column($data['in']['rows'], 'name'));

        $retailer = $data['out']['rows'][0];
        $this->assertNull($retailer['grams']);
        $this->assertSame('6.722', $retailer['purity']);
        $this->assertSame('12.500', $retailer['order_weight']);
        $this->assertSame(3, $retailer['order_pcs']);
        $this->assertSame('0.000', $data['out']['rows'][1]['order_weight']);
        $this->assertSame(0, $data['out']['rows'][1]['order_pcs']);

        // Totals: blank grams count as nothing; TOTAL = OUT + IN.
        $this->assertSame('0.0000', $data['out']['grams']);
        $this->assertSame('7.7290', $data['out']['purity']);
        $this->assertSame('12.5000', $data['out']['order_weight']);
        $this->assertSame(3, $data['out']['order_pcs']);
        $this->assertSame('-434.6060', $data['in']['purity']);
        $this->assertSame('2.2500', $data['in']['order_weight']);
        $this->assertSame(1, $data['in']['order_pcs']);
        $this->assertSame('-426.8770', $data['total']['purity']);
        $this->assertSame('14.7500', $data['total']['order_weight']);
        $this->assertSame(4, $data['total']['order_pcs']);
        $this->assertArrayNotHasKey('role', $data);
    }

    public function test_roles_history_keeps_its_shape_without_order_totals(): void
    {
        $this->signInAs($this->head);
        // The app's Roles History lists only the head's mapped users (2026-12-23).
        \Illuminate\Support\Facades\DB::table('head_employee_mappings')->insert(['company_id' => self::COMPANY, 'head_id' => $this->head->user_id, 'employee_id' => $this->employee->user_id]);

        $data = $this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertArrayNotHasKey('order_weight', $data['out']);
        $this->assertArrayNotHasKey('order_weight', $data['total']);
        $this->assertArrayNotHasKey('order_weight', $data['out']['rows'][0]);
    }

    public function test_every_load_needs_the_special_password(): void
    {
        $this->signInAs($this->head);

        $this->getJson('/api/v1/stock/reports/customers')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/stock/reports/customers', $this->withSpecialPassword('wrong-one'))->assertStatus(422);
    }

    public function test_only_a_head_may_open_it_in_the_app(): void
    {
        $this->signInAs($this->employee);

        $this->getJson('/api/v1/stock/reports/customers', $this->withSpecialPassword())->assertForbidden();
    }

    public function test_another_head_sees_only_its_own_customers(): void
    {
        $otherHead = $this->makeUser('cu_head2', $this->head->role_id, 'BOTH', 0, 0);
        $this->mapTo($otherHead, UserDetail::where('user_name', 'cu_unmapped')->value('user_id'));
        $this->signInAs($otherHead);

        $data = $this->getJson('/api/v1/stock/reports/customers', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertSame(['CU_UNMAPPED'], array_column($data['out']['rows'], 'name'));
        $this->assertSame([], $data['in']['rows']);
        $this->assertSame('55.0000', $data['total']['purity']);
    }

    public function test_the_console_sees_every_customer_with_its_own_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/reports/customers')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $data = $this->getJson('/api/v1/admin/reports/customers', $this->withSpecialPassword())->assertOk()->json('data');
        // Mapped or not.
        $this->assertSame(['CU_UNMAPPED', 'CU_RETAILER', 'CU_MANOJ', 'CU_KARTHIK'], array_column($data['out']['rows'], 'name'));
        $this->assertSame(2, $data['in']['count']);
    }

    public function test_an_app_token_cannot_open_the_console_report(): void
    {
        $this->signInAs($this->head);

        $this->getJson('/api/v1/admin/reports/customers', $this->withSpecialPassword())->assertStatus(401);
    }
}
