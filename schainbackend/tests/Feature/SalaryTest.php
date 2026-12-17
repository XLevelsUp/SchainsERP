<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\CashTxnDetail;
use App\Models\HeadEmployeeMapping;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\SalaryDetail;
use App\Models\SalaryGiven;
use App\Models\SystemLog;
use App\Models\UserDetail;
use App\Services\CashTxnDetailService;
use App\Services\ReportService;
use App\Services\StockOutService;
use App\Support\SalaryCashLink;
use App\Support\SalaryRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Salary (agreed 2026-12-10): Salary Components, Salary Details and Salary
 * Given Details in the admin console, the monthly basic on users, and the
 * Salary Given row a Cash Out to a salary person writes.
 */
class SalaryTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    protected Admin $admin;
    protected Role $salaryRole;
    protected Role $headRole;
    protected UserDetail $head;
    protected UserDetail $salaryPerson;
    protected UserDetail $customer;
    protected SalaryComponent $basic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->headRole = Role::create(['role' => 'HEAD']);
        $this->salaryRole = Role::create(['role' => 'SALARY']);
        $customerRole = Role::create(['role' => 'CUSTOMER']);

        $this->head = $this->makeUser('head_a', '9500000001', $this->headRole, ['rak_cash_balance' => 100000]);
        $this->salaryPerson = $this->makeUser('sudha', '9500000002', $this->salaryRole, [
            'is_salary_person' => true, 'per_day_salary' => 935,
        ]);
        $this->customer = $this->makeUser('customer_a', '9500000003', $customerRole);

        $this->admin = $this->makeAdmin();
        // The migration adds the five legacy components.
        $this->basic = SalaryComponent::where('component_name', 'BASIC SALARY')->firstOrFail();
    }

    private function makeUser(string $userName, string $phone, Role $role, array $extra = []): UserDetail
    {
        return UserDetail::create(array_merge([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => Hash::make('x-pass'),
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => $role->id, 'mailing_name' => $userName, 'category_name' => 'BOTH', 'system_id' => 'SYS_' . $userName,
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ], $extra));
    }

    private function asAdmin(): self
    {
        $this->signInToAdminConsoleAs($this->admin);

        return $this;
    }

    private function detailPayload(array $extra = []): array
    {
        return array_merge([
            'employee_id' => $this->salaryPerson->user_id,
            'head_id' => $this->head->user_id,
            'salary_component_id' => $this->basic->component_id,
            'from_date' => '2026-11-01',
            'to_date' => '2026-11-30',
            'leave_days' => 0,
        ], $extra);
    }

    // ---- the rules -----------------------------------------------------------------

    public function test_per_day_salary_is_the_basic_divided_by_30_5_rounded(): void
    {
        // The legacy figures: 17,000 -> 557, 30,000 -> 984 (983.6), 9,150 -> 300, 26,000 -> 852 (852.46).
        $this->assertSame(557, SalaryRules::perDayFromBasic(17000));
        $this->assertSame(984, SalaryRules::perDayFromBasic(30000));
        $this->assertSame(300, SalaryRules::perDayFromBasic(9150));
        $this->assertSame(852, SalaryRules::perDayFromBasic(26000));
        // Half up: 61 / 30.5 = 2 exactly; 15.25 / 30.5 = 0.5 -> 1 (via 4b + 61 over 122).
        $this->assertSame(2, SalaryRules::perDayFromBasic(61));
        $this->assertSame(0, SalaryRules::perDayFromBasic(0));
    }

    public function test_sundays_are_never_leave_days(): void
    {
        $d = fn (string $s) => CarbonImmutable::parse($s);
        // November 2026: 30 days, 5 Sundays (1, 8, 15, 22, 29).
        $this->assertSame(30, SalaryRules::calendarDays($d('2026-11-01'), $d('2026-11-30')));
        $this->assertSame(25, SalaryRules::leaveableDays($d('2026-11-01'), $d('2026-11-30')));
        // The legacy rows: 1-Aug to 31-Oct = 92 days, 19-Nov to 30-Nov = 12.
        $this->assertSame(92, SalaryRules::calendarDays($d('2026-08-01'), $d('2026-10-31')));
        $this->assertSame(12, SalaryRules::calendarDays($d('2026-11-19'), $d('2026-11-30')));
        // One Sunday alone: nothing can be leave.
        $this->assertSame(0, SalaryRules::leaveableDays($d('2026-11-29'), $d('2026-11-29')));
        $this->assertSame(2, SalaryRules::workingDays($d('2026-11-01'), $d('2026-11-05'), 3));
    }

    // ---- the special password ---------------------------------------------------------

    public function test_every_list_load_needs_the_special_password(): void
    {
        $this->asAdmin();

        foreach (['components', 'details', 'given'] as $list) {
            $this->getJson("/api/v1/admin/salary/{$list}")
                ->assertStatus(422)->assertJsonValidationErrors('special_password');
            $this->getJson("/api/v1/admin/salary/{$list}", $this->withSpecialPassword('wrong'))
                ->assertStatus(422)->assertJsonValidationErrors('special_password');
        }

        $this->getJson('/api/v1/admin/salary/components', $this->withSpecialPassword())
            ->assertOk()
            ->assertJsonCount(5, 'data.components')
            ->assertJsonPath('data.components.3.component_name', 'BASIC SALARY')
            ->assertJsonPath('data.components.3.percentage', '40.00');
    }

    public function test_app_users_cannot_reach_the_salary_pages(): void
    {
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        $this->getJson('/api/v1/admin/salary/components', $this->withSpecialPassword())->assertStatus(401);
    }

    // ---- Salary Components ----------------------------------------------------------------

    public function test_components_are_created_edited_and_deleted(): void
    {
        $this->asAdmin();

        $id = $this->postJson('/api/v1/admin/salary/components', ['component_name' => ' festival ', 'percentage' => '12.5'])
            ->assertCreated()
            ->assertJsonPath('data.component_name', 'FESTIVAL')
            ->assertJsonPath('data.percentage', '12.50')
            ->assertJsonPath('data.is_active', true)
            ->json('data.component_id');

        $this->postJson('/api/v1/admin/salary/components', ['component_name' => 'Festival', 'percentage' => 5])
            ->assertStatus(422)->assertJsonValidationErrors('component_name');
        foreach (['101', '-1', '1.234', 'abc'] as $bad) {
            $this->postJson('/api/v1/admin/salary/components', ['component_name' => 'X' . $bad, 'percentage' => $bad])
                ->assertStatus(422)->assertJsonValidationErrors('percentage');
        }

        $this->putJson("/api/v1/admin/salary/components/{$id}", ['is_active' => false, 'percentage' => 15])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.percentage', '15.00');

        // Deleting needs the special password.
        $this->deleteJson("/api/v1/admin/salary/components/{$id}")->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->deleteJson("/api/v1/admin/salary/components/{$id}", [], $this->withSpecialPassword())->assertOk();
        $this->assertDatabaseMissing('salary_components', ['component_id' => $id]);

        // Each change is in the admin audit log.
        $this->assertSame(
            ['SALARY_COMPONENT_CREATE', 'SALARY_COMPONENT_UPDATE', 'SALARY_COMPONENT_DELETE'],
            SystemLog::where('module', 'ADMIN')->where('action', 'like', 'SALARY_%')->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_a_component_used_by_a_period_cannot_be_deleted(): void
    {
        $this->asAdmin();
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())->assertCreated();

        $this->deleteJson("/api/v1/admin/salary/components/{$this->basic->component_id}", [], $this->withSpecialPassword())
            ->assertStatus(422)
            ->assertJsonValidationErrors('component');
        $this->assertDatabaseHas('salary_components', ['component_id' => $this->basic->component_id]);
    }

    // ---- Salary Details ------------------------------------------------------------------

    public function test_a_period_is_worked_out_on_the_server(): void
    {
        $this->asAdmin();

        // November: 30 days, 2 leave days -> 28 working days x the person's 935 a day.
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload([
            'leave_days' => 2,
            // Sent figures for days and total are ignored.
            'working_days' => 99,
            'total_salary' => 1,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.employee_name', 'SUDHA')
            ->assertJsonPath('data.salary_type', 'BASIC SALARY')
            ->assertJsonPath('data.working_days', 28)
            ->assertJsonPath('data.leave_days', 2)
            ->assertJsonPath('data.per_day_salary', 935)
            ->assertJsonPath('data.total_salary', '26180.00')
            ->assertJsonPath('data.added_by_name', $this->admin->name);

        // A typed per-day salary wins over the person's.
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload([
            'from_date' => '2026-12-01', 'to_date' => '2026-12-05', 'per_day_salary' => 951,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.working_days', 5)
            ->assertJsonPath('data.total_salary', '4755.00');

        $list = $this->getJson('/api/v1/admin/salary/details', $this->withSpecialPassword())->assertOk();
        // Newest period first, with the form's options.
        $this->assertSame('2026-12-01', $list->json('data.details.0.from_date'));
        $this->assertSame([$this->salaryPerson->user_id], array_column($list->json('data.employees'), 'user_id'));
        $this->assertCount(5, $list->json('data.components'));
    }

    public function test_leave_days_cannot_fall_on_sundays(): void
    {
        $this->asAdmin();

        // November has 25 non-Sundays.
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload(['leave_days' => 26]))
            ->assertStatus(422)->assertJsonValidationErrors('leave_days');
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload(['leave_days' => 25]))
            ->assertCreated()
            ->assertJsonPath('data.working_days', 5);
    }

    public function test_bad_periods_are_refused(): void
    {
        $this->asAdmin();

        $cases = [
            [['to_date' => '2026-10-31'], 'to_date'],                      // before From Date
            [['from_date' => '2025-01-01'], 'to_date'],                    // longer than 366 days
            [['employee_id' => $this->customer->user_id], 'employee_id'],  // not a salary person
            [['per_day_salary' => '935.5'], 'per_day_salary'],             // whole rupees
            [['from_date' => '01-11-2026'], 'from_date'],
        ];
        foreach ($cases as [$extra, $field]) {
            $this->postJson('/api/v1/admin/salary/details', $this->detailPayload($extra))
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $this->basic->update(['is_active' => false]);
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())
            ->assertStatus(422)->assertJsonValidationErrors('salary_component_id');

        $this->assertSame(0, SalaryDetail::count());
    }

    public function test_the_same_type_cannot_cover_the_same_days_twice(): void
    {
        $this->asAdmin();
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())->assertCreated();

        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload(['from_date' => '2026-11-30', 'to_date' => '2026-12-05']))
            ->assertStatus(422)->assertJsonValidationErrors('from_date');

        // The next period, and another type for the same days, are fine.
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload(['from_date' => '2026-12-01', 'to_date' => '2026-12-05']))
            ->assertCreated();
        $bonus = SalaryComponent::where('component_name', 'BONUS')->firstOrFail();
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload(['salary_component_id' => $bonus->component_id]))
            ->assertCreated();
    }

    public function test_deleting_a_period_needs_the_special_password(): void
    {
        $this->asAdmin();
        // A period saved before 2026-12-17: no cash entry, so it can still go.
        $id = $this->legacyPeriod()->salary_id;

        $this->deleteJson("/api/v1/admin/salary/details/{$id}")->assertStatus(422);
        $this->deleteJson("/api/v1/admin/salary/details/{$id}", [], $this->withSpecialPassword())->assertOk();
        $this->assertSame(0, SalaryDetail::count());
    }

    /** A period as saved before the cash link: no head, no cash entry. */
    private function legacyPeriod(): SalaryDetail
    {
        return SalaryDetail::create([
            'employee_id' => $this->salaryPerson->user_id,
            'salary_component_id' => $this->basic->component_id,
            'from_date' => '2026-10-01',
            'to_date' => '2026-10-31',
            'working_days' => 31,
            'leave_days' => 0,
            'per_day_salary' => 935,
            'total_salary' => '28985.00',
        ]);
    }

    // ---- Salary Details -> Cash Management (2026-12-17) -----------------------------------

    public function test_a_saved_period_goes_into_cash_management_as_in(): void
    {
        $this->asAdmin();

        // November: 28 working days x 935 = 26,180.
        $saved = $this->postJson('/api/v1/admin/salary/details', $this->detailPayload(['leave_days' => 2]))
            ->assertCreated()
            ->assertJsonPath('data.head_id', $this->head->user_id)
            ->assertJsonPath('data.head_name', 'HEAD_A')
            ->json('data');

        $txn = CashTxnDetail::findOrFail($saved['cash_txn_id']);
        $this->assertSame('SALARY', $txn->type);
        $this->assertSame($this->salaryPerson->user_id, (int) $txn->sender_id);
        $this->assertSame($this->head->user_id, (int) $txn->recipient_id);
        $this->assertSame('26180.00', (string) $txn->amount);
        $this->assertSame('CASH_ON_HAND', $txn->payment_method);
        $this->assertSame('BASIC SALARY 01-Nov-2026 to 30-Nov-2026 (28 × 935)', $txn->remarks);
        $this->assertSame(SalaryCashLink::CONSOLE_ADDED_BY, (int) $txn->added_by);

        // Only the person's cash moves: down by the total (what we owe them).
        $this->assertEquals(-26180, (float) $this->salaryPerson->fresh()->rak_cash_balance);
        $this->assertEquals(100000, (float) $this->head->fresh()->rak_cash_balance);
        $this->assertSame('0.00', (string) $txn->sender_opening_cash);
        $this->assertSame('-26180.00', (string) $txn->sender_closing_cash);
        $this->assertSame('100000.00', (string) $txn->recipient_opening_cash);
        $this->assertSame('100000.00', (string) $txn->recipient_closing_cash);

        // Not a payment, so nothing in Salary Given Details.
        $this->assertSame(0, SalaryGiven::count());

        // In the system log, credited to the admin.
        $log = SystemLog::where('action', 'SALARY_GENERATED')->firstOrFail();
        $this->assertSame($txn->txn_id, (int) $log->reference_id);
        $this->assertSame('cash_txn_details', $log->reference_table);
        $this->assertSame($this->admin->id, (int) $log->admin_id);
        $this->assertNull($log->user_id);

        // The head's In history on Cash Management lists it, with or without the person picked.
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
        foreach (["head_id={$this->head->user_id}", "head_id={$this->head->user_id}&cash_user_id={$this->salaryPerson->user_id}"] as $query) {
            $this->getJson("/api/v1/cash-txn-details/in-history?{$query}")
                ->assertOk()
                ->assertJsonCount(1, 'data.data')
                ->assertJsonPath('data.data.0.txn_id', $txn->txn_id)
                ->assertJsonPath('data.data.0.type', 'SALARY');
        }
        $this->getJson("/api/v1/cash-txn-details/out-history?head_id={$this->head->user_id}")
            ->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_paying_the_salary_settles_it(): void
    {
        $this->asAdmin();
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())->assertCreated(); // 30 x 935 = 28,050

        // Cash Management's Pay: the head -> the person.
        $pay = app(CashTxnDetailService::class)->storeExpense([
            'sender_id' => $this->head->user_id,
            'recipient_id' => $this->salaryPerson->user_id,
            'amount' => 28050,
            'payment_method' => 'CASH_ON_HAND',
        ], $this->head->user_id);

        // The person is settled; the head is down by the cash really paid.
        $this->assertEquals(0, (float) $this->salaryPerson->fresh()->rak_cash_balance);
        $this->assertEquals(71950, (float) $this->head->fresh()->rak_cash_balance);
        $this->assertDatabaseHas('salary_given_details', ['cash_txn_id' => $pay->txn_id, 'source' => 'CASH']);

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
        $this->getJson("/api/v1/cash-txn-details/out-history?head_id={$this->head->user_id}&cash_user_id={$this->salaryPerson->user_id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.txn_id', $pay->txn_id);
    }

    public function test_the_head_must_be_an_active_head(): void
    {
        $this->asAdmin();
        $inactiveHead = $this->makeUser('head_off', '9500000004', $this->headRole, ['is_active' => false]);

        $cases = [
            ['head_id' => null],
            ['head_id' => $this->customer->user_id],
            ['head_id' => $inactiveHead->user_id],
            ['head_id' => 999999],
        ];
        foreach ($cases as $extra) {
            $this->postJson('/api/v1/admin/salary/details', $this->detailPayload($extra))
                ->assertStatus(422)->assertJsonValidationErrors('head_id');
        }

        $this->assertSame(0, SalaryDetail::count());
        $this->assertSame(0, CashTxnDetail::count());
        $this->assertEquals(0, (float) $this->salaryPerson->fresh()->rak_cash_balance);
    }

    public function test_a_period_in_cash_management_cannot_be_deleted(): void
    {
        $this->asAdmin();
        $saved = $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())->json('data');

        $this->deleteJson("/api/v1/admin/salary/details/{$saved['salary_id']}", [], $this->withSpecialPassword())
            ->assertStatus(422)
            ->assertJsonValidationErrors('salary');
        $this->assertDatabaseHas('salary_details', ['salary_id' => $saved['salary_id']]);
        $this->assertDatabaseHas('cash_txn_details', ['txn_id' => $saved['cash_txn_id']]);
    }

    public function test_the_salary_cash_entry_cannot_be_edited_in_cash_management(): void
    {
        $this->asAdmin();
        $txnId = $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())->json('data.cash_txn_id');

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
        $this->putJson("/api/v1/cash-txn-details/{$txnId}", ['amount' => 1])
            ->assertStatus(422)
            ->assertJsonPath('message', "This is a salary saved on Salary Details; it can't be edited here.");
        $this->assertSame('28050.00', (string) CashTxnDetail::findOrFail($txnId)->amount);
    }

    public function test_the_details_list_offers_heads_and_each_persons_head_lists(): void
    {
        $this->asAdmin();
        $otherHead = $this->makeUser('head_b', '9500000005', $this->headRole);
        $this->makeUser('head_off', '9500000006', $this->headRole, ['is_active' => false]);
        // Head lists (no separate Cash heads since 2026-12-17).
        HeadEmployeeMapping::create(['head_id' => $otherHead->user_id, 'employee_id' => $this->salaryPerson->user_id]);

        $list = $this->getJson('/api/v1/admin/salary/details', $this->withSpecialPassword())->assertOk();

        $this->assertSame(['HEAD_A', 'HEAD_B'], array_column($list->json('data.heads'), 'name'));
        $this->assertSame([$otherHead->user_id], $list->json('data.employees.0.head_ids'));
    }

    public function test_the_cash_management_green_box(): void
    {
        $this->asAdmin();
        $bonus = SalaryComponent::where('component_name', 'BONUS')->firstOrFail();
        $this->legacyPeriod(); // October, no cash entry
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload(['from_date' => '2026-12-01', 'to_date' => '2026-12-17']))->assertCreated();
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload([
            'from_date' => '2026-12-01', 'to_date' => '2026-12-17', 'salary_component_id' => $bonus->component_id, 'per_day_salary' => 100,
        ]))->assertCreated();
        // An earlier period ending sooner is not the latest.
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())->assertCreated();

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
        // 1-17 Dec: 17 days x 935 = 15,895 plus 17 x 100 = 1,700.
        $this->getJson("/api/v1/cash-txn-details/salary-summary?user_id={$this->salaryPerson->user_id}")
            ->assertOk()
            ->assertJsonPath('data.is_salary_person', true)
            ->assertJsonPath('data.name', 'SUDHA')
            ->assertJsonPath('data.period.from_date', '2026-12-01')
            ->assertJsonPath('data.period.to_date', '2026-12-17')
            ->assertJsonPath('data.period.total_salary', '17595.00')
            ->assertJsonPath('data.period.salary_types', ['BASIC SALARY', 'BONUS'])
            // Owed: 17,595 + November's 28,050 (October has no cash entry).
            ->assertJsonPath('data.cash_balance', '-45645.00');

        // Someone without a period: no period.
        $this->getJson("/api/v1/cash-txn-details/salary-summary?user_id={$this->customer->user_id}")
            ->assertOk()
            ->assertJsonPath('data.is_salary_person', false)
            ->assertJsonPath('data.period', null);

        $this->getJson('/api/v1/cash-txn-details/salary-summary')->assertStatus(422);
        $this->getJson('/api/v1/cash-txn-details/salary-summary?user_id=999999')->assertStatus(404);

        // A user who can't act as head reads only their own.
        Passport::actingAs(AuthUser::findOrFail($this->customer->user_id));
        $this->getJson("/api/v1/cash-txn-details/salary-summary?user_id={$this->salaryPerson->user_id}")->assertStatus(403);
    }

    public function test_one_day_action_and_the_dashboard_leave_the_salary_out(): void
    {
        $this->asAdmin();
        $this->postJson('/api/v1/admin/salary/details', $this->detailPayload())->assertCreated();

        $today = now()->toDateString();
        $totals = app(ReportService::class)->getOneDayTotals(null, $today);
        $this->assertSame(0, $totals['cash']['in']['entries']);
        $this->assertSame(0, $totals['cash']['out']['entries']);

        $report = app(ReportService::class)->getOneDayActionReport(['from_date' => $today, 'section' => 'cash'], null);
        $this->assertSame(0, $report['cash']['total_count']);

        // A real Pay still counts.
        app(CashTxnDetailService::class)->storeExpense([
            'sender_id' => $this->head->user_id, 'recipient_id' => $this->salaryPerson->user_id,
            'amount' => 1000, 'payment_method' => 'CASH_ON_HAND',
        ], $this->head->user_id);
        $this->assertSame(1, app(ReportService::class)->getOneDayTotals(null, $today)['cash']['out']['entries']);
    }

    // ---- Salary Given Details --------------------------------------------------------------

    public function test_a_payment_can_be_recorded_by_hand(): void
    {
        $this->asAdmin();

        $this->postJson('/api/v1/admin/salary/given', [
            'employee_id' => $this->salaryPerson->user_id,
            'given_date' => '2026-12-09',
            'amount' => '27500',
            'remarks' => ' SAL ',
        ])
            ->assertCreated()
            ->assertJsonPath('data.source', 'MANUAL')
            ->assertJsonPath('data.amount', '27500.00')
            ->assertJsonPath('data.remarks', 'SAL')
            ->assertJsonPath('data.cash_txn_id', null)
            ->assertJsonPath('data.added_by_name', $this->admin->name);

        // No cash moves.
        $this->assertEquals(0, (float) $this->salaryPerson->fresh()->rak_cash_balance);

        foreach (['0', '-5', '10.555', 'x'] as $bad) {
            $this->postJson('/api/v1/admin/salary/given', [
                'employee_id' => $this->salaryPerson->user_id, 'given_date' => '2026-12-09', 'amount' => $bad,
            ])->assertStatus(422)->assertJsonValidationErrors('amount');
        }
        $this->postJson('/api/v1/admin/salary/given', [
            'employee_id' => $this->customer->user_id, 'given_date' => '2026-12-09', 'amount' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors('employee_id');
    }

    public function test_cash_out_to_a_salary_person_is_recorded_and_follows_edits(): void
    {
        $txn = app(CashTxnDetailService::class)->storeExpense([
            'sender_id' => $this->head->user_id,
            'recipient_id' => $this->salaryPerson->user_id,
            'amount' => 12000,
            'payment_method' => 'CASH_ON_HAND',
            'remarks' => 'NOV RENT',
        ], $this->head->user_id);

        $given = SalaryGiven::where('cash_txn_id', $txn->txn_id)->firstOrFail();
        $this->assertSame('CASH', $given->source);
        $this->assertSame($this->salaryPerson->user_id, (int) $given->employee_id);
        $this->assertSame('12000.00', (string) $given->amount);
        $this->assertSame('NOV RENT', $given->remarks);
        $this->assertSame($txn->created_at->toDateString(), $given->given_date->toDateString());
        $this->assertSame($this->head->user_id, (int) $given->added_by_user_id);

        // The cash itself moved exactly as before.
        $this->assertEquals(88000, (float) $this->head->fresh()->rak_cash_balance);
        $this->assertEquals(12000, (float) $this->salaryPerson->fresh()->rak_cash_balance);

        // Editing the cash entry keeps the row in step.
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
        $this->putJson("/api/v1/cash-txn-details/{$txn->txn_id}", ['amount' => 11500, 'remarks' => 'NOV RENT PART'])->assertOk();
        $given->refresh();
        $this->assertSame('11500.00', (string) $given->amount);
        $this->assertSame('NOV RENT PART', $given->remarks);
        $this->assertSame(1, SalaryGiven::count());

        // The console lists it with its cash entry and who paid.
        $this->asAdmin();
        $this->getJson('/api/v1/admin/salary/given', $this->withSpecialPassword())
            ->assertOk()
            ->assertJsonPath('data.given.0.cash_txn_id', $txn->txn_id)
            ->assertJsonPath('data.given.0.source', 'CASH')
            ->assertJsonPath('data.given.0.added_by_name', 'HEAD_A');
    }

    public function test_the_stock_pages_cash_out_is_recorded_too(): void
    {
        $txn = app(StockOutService::class)->createCashOut([
            'given_to' => $this->salaryPerson->user_id,
            'amount' => 500,
        ], $this->head->user_id);

        $this->assertDatabaseHas('salary_given_details', ['cash_txn_id' => $txn->txn_id, 'source' => 'CASH']);
    }

    public function test_other_cash_entries_are_not_salary(): void
    {
        $service = app(CashTxnDetailService::class);

        // Paying someone who isn't a salary person.
        $service->storeExpense([
            'sender_id' => $this->head->user_id, 'recipient_id' => $this->customer->user_id,
            'amount' => 100, 'payment_method' => 'CASH_ON_HAND',
        ], $this->head->user_id);
        // Receiving cash from a salary person (Cash In).
        $service->storeIncome([
            'sender_id' => $this->salaryPerson->user_id, 'recipient_id' => $this->head->user_id,
            'amount' => 100, 'payment_method' => 'CASH_ON_HAND',
        ], $this->head->user_id);

        $this->assertSame(0, SalaryGiven::count());
    }

    // ---- the monthly basic on users ---------------------------------------------------------

    public function test_a_monthly_basic_sets_the_per_day_salary(): void
    {
        $this->asAdmin();

        $id = $this->postJson('/api/v1/admin/user-details', [
            'user_name' => 'security',
            'phone_no' => '9500000010',
            'role_id' => $this->salaryRole->id,
            'address' => '-', 'signature' => '-', 'code' => '-', 'proff' => '-',
            'mailing_name' => 'security', 'category_name' => 'GRAMS', 'system_id' => 'SYS_SECURITY',
            'is_salary_person' => true,
            'monthly_basic_salary' => 17000,
            'per_day_salary' => 1,
        ])->assertCreated()->json('data.user.user_id');

        $user = UserDetail::findOrFail($id);
        $this->assertSame(17000, $user->monthly_basic_salary);
        $this->assertEquals(557, $user->per_day_salary);

        // Changing the basic changes the per-day salary.
        $this->putJson("/api/v1/admin/user-details/{$id}", ['monthly_basic_salary' => 30000])->assertOk();
        $this->assertEquals(984, $user->fresh()->per_day_salary);

        // Clearing it keeps the per-day salary as typed.
        $this->putJson("/api/v1/admin/user-details/{$id}", ['monthly_basic_salary' => null, 'per_day_salary' => 700])->assertOk();
        $this->assertNull($user->fresh()->monthly_basic_salary);
        $this->assertEquals(700, $user->fresh()->per_day_salary);

        $this->putJson("/api/v1/admin/user-details/{$id}", ['monthly_basic_salary' => '17000.50'])
            ->assertStatus(422)->assertJsonValidationErrors('monthly_basic_salary');
    }
}
