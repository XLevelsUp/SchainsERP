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
 * The company group's Employees page (2026-12-02): the balance sheet for
 * the EMPLOYEE-role users (active or not; in the app only the head's mapped
 * ones, 2026-12-23), Grams / Purity to 4 decimals,
 * Per(%) from the 3-decimal values like the legacy screen, outside vendors
 * flagged. Heads only in the app; an admin's special password every load.
 */
class EmployeesReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private UserDetail $head;
    private UserDetail $employee;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin('em_console');
        $headRole = Role::create(['role' => 'HEAD']);
        $employeeRole = Role::create(['role' => 'employee']);
        $salaryRole = Role::create(['role' => 'SALARY']);

        $this->head = $this->makeUser('em_head', $headRole->id, 100, 90);
        // The legacy screen's figures.
        $this->employee = $this->makeUser('em_rabi', $employeeRole->id, 105.28, 96.5399);
        $this->makeUser('em_polish', $employeeRole->id, 118.513, 101.993);
        $this->makeUser('em_toton', $employeeRole->id, 0.01, 0.006);
        $this->makeUser('em_jobwork', $employeeRole->id, 1.63, 1.496, ['is_outside_vendor' => true]);
        // A switched-off employee is still listed.
        $this->makeUser('em_kambi', $employeeRole->id, 0, 0, ['is_active' => false]);
        $this->makeUser('em_surjith', $employeeRole->id, -0.001, -0.001);
        $this->makeUser('em_raju', $employeeRole->id, -0.0002, -0.0002, ['is_outside_vendor' => true]);
        $this->makeUser('em_casting', $employeeRole->id, 0.051, -0.001);
        // Left out: other roles and deleted employees.
        $this->makeUser('em_salary', $salaryRole->id, 5, 4);
        $this->makeUser('em_gone', $employeeRole->id, 5, 4, ['is_delete' => true]);

        // The app lists only the head's mapped employees (2026-12-23).
        foreach (UserDetail::where('role_id', $employeeRole->id)->pluck('user_id') as $id) {
            $this->mapTo($this->head, $id);
        }
        // Left out of the app: an employee mapped to nobody.
        $this->makeUser('em_unmapped', $employeeRole->id, 7, 6);
    }

    private function mapTo(UserDetail $head, int $userId): void
    {
        DB::table('head_employee_mappings')->insert(['company_id' => self::COMPANY, 'head_id' => $head->user_id, 'employee_id' => $userId]);
    }

    private function makeUser(string $userName, int $roleId, float $grams, float $purity, array $extra = []): UserDetail
    {
        static $phone = 9740000000;
        $user = UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => (string) ++$phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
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

    private function rows(array $data): \Illuminate\Support\Collection
    {
        return collect(array_merge($data['out']['rows'], $data['in']['rows']))->keyBy('name');
    }

    public function test_a_head_sees_its_mapped_employees_to_four_decimals(): void
    {
        $this->signInAs($this->head);

        $data = $this->getJson('/api/v1/stock/reports/employees', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertSame(['EM_POLISH', 'EM_RABI', 'EM_JOBWORK', 'EM_TOTON', 'EM_KAMBI'], array_column($data['out']['rows'], 'name'));
        $this->assertSame(['EM_SURJITH', 'EM_RAJU', 'EM_CASTING'], array_column($data['in']['rows'], 'name'));

        $rows = $this->rows($data);
        $this->assertSame('105.2800', $rows['EM_RABI']['grams']);
        $this->assertSame('96.5399', $rows['EM_RABI']['purity']);
        $this->assertSame('-0.0002', $rows['EM_RAJU']['purity']);
        $this->assertTrue($rows['EM_JOBWORK']['is_outside_vendor']);
        $this->assertTrue($rows['EM_RAJU']['is_outside_vendor']);
        $this->assertFalse($rows['EM_RABI']['is_outside_vendor']);
        $this->assertArrayNotHasKey('order_weight', $rows['EM_RABI']);

        $this->assertSame('225.4330', $data['out']['grams']);
        $this->assertSame('-0.0022', $data['in']['purity']);
    }

    public function test_per_cent_comes_from_the_three_decimal_values_like_the_legacy_screen(): void
    {
        $this->signInAs($this->head);

        $rows = $this->rows($this->getJson('/api/v1/stock/reports/employees', $this->withSpecialPassword())->json('data'));

        $this->assertSame('86.061', $rows['EM_POLISH']['percent']);
        $this->assertSame('60.000', $rows['EM_TOTON']['percent']);
        $this->assertSame('100.000', $rows['EM_SURJITH']['percent']);
        // -0.0002 / -0.0002 rounds to -0.000 / -0.000: 0, not 100.
        $this->assertSame('0.000', $rows['EM_RAJU']['percent']);
        $this->assertSame('0.000', $rows['EM_CASTING']['percent']);

        // Roles History follows the same rule.
        $rh = $this->rows($this->getJson('/api/v1/stock/reports/roles-history', $this->withSpecialPassword())->json('data'));
        $this->assertSame('0.000', $rh['EM_RAJU']['percent']);
        $this->assertSame('-0.000', $rh['EM_RAJU']['purity']);
    }

    public function test_every_load_needs_the_special_password_and_heads_only(): void
    {
        $this->signInAs($this->head);
        $this->getJson('/api/v1/stock/reports/employees')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/stock/reports/employees', $this->withSpecialPassword('wrong-one'))->assertStatus(422);

        $this->signInAs($this->employee);
        $this->getJson('/api/v1/stock/reports/employees', $this->withSpecialPassword())->assertForbidden();
    }

    public function test_another_head_sees_only_its_own_employees(): void
    {
        $otherHead = $this->makeUser('em_head2', $this->head->role_id, 0, 0);
        $this->mapTo($otherHead, UserDetail::where('user_name', 'em_unmapped')->value('user_id'));
        $this->signInAs($otherHead);

        $data = $this->getJson('/api/v1/stock/reports/employees', $this->withSpecialPassword())->assertOk()->json('data');

        $this->assertSame(['EM_UNMAPPED'], array_column($data['out']['rows'], 'name'));
        $this->assertSame([], $data['in']['rows']);
    }

    public function test_the_console_sees_every_employee_with_its_own_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/reports/employees')->assertStatus(422);
        $data = $this->getJson('/api/v1/admin/reports/employees', $this->withSpecialPassword())->assertOk()->json('data');
        // Mapped or not.
        $this->assertSame(['EM_POLISH', 'EM_RABI', 'EM_UNMAPPED', 'EM_JOBWORK', 'EM_TOTON', 'EM_KAMBI'], array_column($data['out']['rows'], 'name'));
        $this->assertSame(3, $data['in']['count']);
    }
}
