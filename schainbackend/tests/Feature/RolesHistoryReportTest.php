<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roles History (2026-12-01): every active user's balance (in the app only
 * the head's mapped users, 2026-12-23), split OUT (0 or more) /
 * IN (negative) by the purity sign, with TOTAL = OUT + IN, optionally for
 * one role. Heads only in the app; every admin in the console.
 */
class RolesHistoryReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private Role $headRole;
    private Role $employeeRole;
    private Role $customerRole;
    private UserDetail $head;
    private UserDetail $employee;
    private \App\Models\Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Every load needs an admin's special password (2026-12-02).
        $this->admin = $this->makeAdmin('rh_console');

        $this->headRole = Role::create(['role' => 'HEAD']);
        $this->employeeRole = Role::create(['role' => 'EMPLOYEE']);
        $this->customerRole = Role::create(['role' => 'CUSTOMER']);
        $salaryRole = Role::create(['role' => 'SALARY']);
        $adminRole = Role::create(['role' => 'ADMIN']);

        $this->head = $this->makeUser('rh_head', $this->headRole->id, 'BOTH', 414.722, 98.692);
        // The legacy figures: POLISH 197.121 / 163.03 = 82.706 %.
        $this->employee = $this->makeUser('rh_polish', $this->employeeRole->id, 'BOTH', 197.121, 163.03,
            ['last_txn_date' => '2026-12-01 15:48:00']);
        $this->makeUser('rh_filing', $this->employeeRole->id, 'BOTH', 142.094, 111.773, ['is_outside_vendor' => true]);
        $this->makeUser('rh_zero', $this->employeeRole->id, 'BOTH', 0, 0);
        // +grams but -purity: IN, and Per(%) 0 (signs differ).
        $this->makeUser('rh_casting', $this->employeeRole->id, 'BOTH', 0.051, -0.001);
        $this->makeUser('rh_bapi', $this->employeeRole->id, 'BOTH', -21.152, -16.687);
        // A tiny negative shows as -0 and is IN.
        $this->makeUser('rh_raju', $this->employeeRole->id, 'BOTH', -0.00001, -0.00001);
        // A PURITY customer has no grams; a GRAMS salary person no purity.
        $this->makeUser('rh_gopi', $this->customerRole->id, 'PURITY', 5, -0.006);
        $this->makeUser('rh_retailer', $this->customerRole->id, 'PURITY', 0, 6.722);
        $this->makeUser('rh_dayal', $salaryRole->id, 'GRAMS', 0, 99);
        // Left out: ADMIN role and deleted users.
        $this->makeUser('rh_admin', $adminRole->id, 'BOTH', 1000, 1000);
        $this->makeUser('rh_deleted', $this->employeeRole->id, 'BOTH', 1000, 1000, ['is_delete' => true]);

        // The app lists only the head's mapped users (2026-12-23): map every
        // user above to the head (not the head itself).
        $this->mapToHead(UserDetail::where('user_id', '<>', $this->head->user_id)->pluck('user_id')->all());
    }

    /** Head Employee Mappings rows: these users under the head. */
    private function mapToHead(array $userIds): void
    {
        foreach ($userIds as $id) {
            DB::table('head_employee_mappings')->insert(['company_id' => self::COMPANY, 'head_id' => $this->head->user_id, 'employee_id' => $id]);
        }
    }

    private function makeUser(string $userName, int $roleId, string $category, float $grams, float $purity, array $extra = []): UserDetail
    {
        static $phone = 9720000000;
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

    private function names(array $section): array
    {
        return array_column($section['rows'], 'name');
    }

    public function test_a_head_sees_its_mapped_users_balance_split_out_and_in(): void
    {
        $this->signInAs($this->head);

        $data = $this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertNull($data['role']);
        // OUT: grams highest first, a blank counting as 0; ties by purity.
        // The head itself isn't mapped to itself, so it isn't listed.
        $this->assertSame(['RH_POLISH', 'RH_FILING', 'RH_RETAILER', 'RH_DAYAL', 'RH_ZERO'], $this->names($data['out']));
        // IN: grams lowest first.
        $this->assertSame(['RH_BAPI', 'RH_RAJU', 'RH_GOPI', 'RH_CASTING'], $this->names($data['in']));

        $rows = collect(array_merge($data['out']['rows'], $data['in']['rows']))->keyBy('name');
        $this->assertSame('197.121', $rows['RH_POLISH']['grams']);
        $this->assertSame('163.030', $rows['RH_POLISH']['purity']);
        $this->assertSame('82.706', $rows['RH_POLISH']['percent']);
        $this->assertSame('78.891', $rows['RH_BAPI']['percent']);
        $this->assertSame('0.000', $rows['RH_CASTING']['percent']);
        $this->assertSame('-0.000', $rows['RH_RAJU']['grams']);
        $this->assertNull($rows['RH_GOPI']['grams']);
        $this->assertSame('-0.006', $rows['RH_GOPI']['purity']);
        $this->assertNull($rows['RH_DAYAL']['purity']);
        $this->assertSame('0.000', $rows['RH_DAYAL']['grams']);
        $this->assertTrue($rows['RH_FILING']['is_outside_vendor']);
        $this->assertFalse($rows['RH_POLISH']['is_outside_vendor']);
        $this->assertStringStartsWith('2026-12-01 15:48', (string) $rows['RH_POLISH']['last_txn_date']);
        $this->assertSame('EMPLOYEE', $rows['RH_POLISH']['role_name']);

        // Totals leave the blanks out; TOTAL = OUT + IN.
        $this->assertSame('339.2150', $data['out']['grams']);
        $this->assertSame('281.5250', $data['out']['purity']);
        $this->assertSame('-21.1010', $data['in']['grams']);
        $this->assertSame('-16.6940', $data['in']['purity']);
        $this->assertSame('318.1140', $data['total']['grams']);
        $this->assertSame('264.8310', $data['total']['purity']);
        $this->assertSame(5, $data['out']['count']);
        $this->assertArrayNotHasKey('grams_raw', $data['out']);
    }

    public function test_the_role_filter_narrows_to_one_role(): void
    {
        $this->signInAs($this->head);

        $data = $this->getJson("/api/v1/stock/reports/roles-history?role_id={$this->employeeRole->id}", $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertSame('EMPLOYEE', $data['role']['role']);
        $this->assertSame(['RH_POLISH', 'RH_FILING', 'RH_ZERO'], $this->names($data['out']));
        $this->assertSame(['RH_BAPI', 'RH_RAJU', 'RH_CASTING'], $this->names($data['in']));
        $this->assertSame('339.2150', $data['out']['grams']);
        $this->assertSame('-21.1010', $data['in']['grams']);
    }

    public function test_the_app_lists_only_the_heads_mapped_active_users(): void
    {
        // Another head's user, and a mapped user switched off.
        $otherHead = $this->makeUser('rh_head2', $this->headRole->id, 'BOTH', 10, 9);
        $other = $this->makeUser('rh_others', $this->employeeRole->id, 'BOTH', 50, 40);
        DB::table('head_employee_mappings')->insert(['company_id' => self::COMPANY, 'head_id' => $otherHead->user_id, 'employee_id' => $other->user_id]);
        $off = $this->makeUser('rh_off', $this->employeeRole->id, 'BOTH', 60, 50, ['is_active' => false]);
        $this->mapToHead([$off->user_id]);

        $this->signInAs($this->head);
        $data = $this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword())->assertOk()->json('data');
        $names = array_merge($this->names($data['out']), $this->names($data['in']));
        $this->assertNotContains('RH_OTHERS', $names);
        $this->assertNotContains('RH_HEAD2', $names);
        $this->assertNotContains('RH_OFF', $names);
        $this->assertContains('RH_POLISH', $names);

        // The other head sees only its own user.
        $this->signInAs($otherHead);
        $theirs = $this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword())->assertOk()->json('data');
        $this->assertSame(['RH_OTHERS'], $this->names($theirs['out']));
        $this->assertSame([], $theirs['in']['rows']);

        // The console sees every active user, mapped or not, but not the switched-off one.
        $this->signInToAdminConsoleAs($this->admin);
        $all = $this->getJson('/api/v1/admin/reports/roles-history', $this->withSpecialPassword())->assertOk()->json('data');
        $allNames = array_merge($this->names($all['out']), $this->names($all['in']));
        $this->assertContains('RH_OTHERS', $allNames);
        $this->assertContains('RH_HEAD2', $allNames);
        $this->assertContains('RH_HEAD', $allNames);
        $this->assertNotContains('RH_OFF', $allNames);
    }

    public function test_bad_role_is_a_validation_error(): void
    {
        $this->signInAs($this->head);

        $this->getJson('/api/v1/stock/reports/roles-history?role_id=999999', $this->withSpecialPassword())->assertStatus(422)->assertJsonValidationErrors('role_id');
        $this->getJson('/api/v1/stock/reports/roles-history?role_id=abc', $this->withSpecialPassword())->assertStatus(422);
    }

    public function test_only_a_head_may_open_it_in_the_app(): void
    {
        $this->signInAs($this->employee);

        $this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword())->assertForbidden();
    }

    public function test_the_console_sees_every_active_user_and_filters_by_role(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $data = $this->getJson('/api/v1/admin/reports/roles-history', $this->withSpecialPassword())->assertOk()->json('data');
        $this->assertSame(6, $data['out']['count']);
        $this->assertSame(4, $data['in']['count']);

        $customers = $this->getJson("/api/v1/admin/reports/roles-history?role_id={$this->customerRole->id}", $this->withSpecialPassword())->assertOk()->json('data');
        $this->assertSame(['RH_RETAILER'], $this->names($customers['out']));
        $this->assertSame(['RH_GOPI'], $this->names($customers['in']));

        $this->getJson('/api/v1/admin/reports/roles-history?role_id=999999', $this->withSpecialPassword())->assertStatus(422);
    }

    public function test_an_app_token_cannot_open_the_console_report(): void
    {
        $this->signInAs($this->head);

        $this->getJson('/api/v1/admin/reports/roles-history', $this->withSpecialPassword())->assertStatus(401);
    }

    /* ------------------------------------------- special password (2026-12-02) */

    public function test_the_app_report_needs_an_admins_special_password_on_every_load(): void
    {
        $this->signInAs($this->head);
        $url = '/api/v1/stock/reports/roles-history';

        $this->getJson($url)->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson($url, $this->withSpecialPassword('wrong-one'))->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson($url, $this->withSpecialPassword())->assertOk();
        // Only their own company's admin's: another company's is refused (2026-12-30).
        $other = \App\Models\Company::create(['name' => 'OTHER CO', 'code' => 'OTHER', 'is_active' => true]);
        $this->makeAdmin('rh_other', ['special_password_hash' => \Illuminate\Support\Facades\Hash::make('other-special')], $other->id);
        $this->getJson($url, $this->withSpecialPassword('other-special'))->assertStatus(422);
    }

    public function test_an_inactive_admins_special_password_is_refused(): void
    {
        $this->admin->update([
            'is_active' => false,
            'special_password_hash' => \Illuminate\Support\Facades\Hash::make('off-special'),
        ]);
        $this->signInAs($this->head);

        $this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword('off-special'))->assertStatus(422);
    }

    public function test_five_wrong_tries_lock_the_check_for_that_user(): void
    {
        $this->signInAs($this->head);
        $url = '/api/v1/stock/reports/roles-history';

        for ($i = 0; $i < 5; $i++) {
            $this->getJson($url, $this->withSpecialPassword('wrong-one'))->assertStatus(422);
        }
        $this->getJson($url, $this->withSpecialPassword())->assertStatus(429);
    }

    public function test_the_head_rule_still_comes_first(): void
    {
        $this->signInAs($this->employee);

        $this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword())->assertForbidden();
    }

    public function test_the_console_report_needs_the_admins_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/reports/roles-history')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/admin/reports/roles-history', $this->withSpecialPassword('wrong-one'))->assertStatus(422);
        $this->getJson('/api/v1/admin/reports/roles-history', $this->withSpecialPassword())->assertOk();
    }

    public function test_the_other_company_pages_check_the_password_on_opening(): void
    {
        // App: any signed-in user, an admin's special password.
        $this->signInAs($this->employee);
        $this->postJson('/api/v1/company/verify-password')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->postJson('/api/v1/company/verify-password', [], $this->withSpecialPassword('wrong-one'))->assertStatus(422);
        $this->postJson('/api/v1/company/verify-password', [], $this->withSpecialPassword())->assertOk()->assertJson(['success' => true]);

        // Console: the signed-in admin's own special password.
        $this->signInToAdminConsoleAs($this->admin);
        $this->postJson('/api/v1/admin/company/verify-password')->assertStatus(422);
        $this->postJson('/api/v1/admin/company/verify-password', [], $this->withSpecialPassword())->assertOk();
    }
}
