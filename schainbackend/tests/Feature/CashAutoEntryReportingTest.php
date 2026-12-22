<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\CashTxnDetail;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Auto Entry is the head's own petty expense (tea, snacks): Given By = head,
 * Given To = the user, only the head's Hand Cash goes down (2026-12-22).
 * It used to match neither Cash Management history (the out-history left the
 * type out, the in-history wanted the head as recipient) and the reports
 * counted it as a Receive. Now it is a Pay everywhere.
 */
class CashAutoEntryReportingTest extends TestCase
{
    use RefreshDatabase;

    protected UserDetail $head;
    protected UserDetail $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->head = $this->makeUser('ae_head', Role::create(['role' => 'HEAD'])->id, '9320000001', 10000);
        $this->user = $this->makeUser('ae_user', Role::create(['role' => 'PURCHASE'])->id, '9320000002', 500);

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
    }

    private function makeUser(string $userName, int $roleId, string $phone, float $cash): UserDetail
    {
        return UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => $cash, 'rak_rtgs_balance' => 0,
        ]);
    }

    private function autoEntry(float $amount): int
    {
        $this->postJson('/api/v1/cash-txn-details/auto-entry', [
            'type' => 'AUTO_ENTRY',
            'head_id' => $this->head->user_id,
            'cash_user_id' => $this->user->user_id,
            'transactions' => [['amount' => $amount, 'remarks' => 'zz tea']],
        ])->assertSuccessful();

        return (int) CashTxnDetail::where('type', 'AUTO_ENTRY')->latest('txn_id')->value('txn_id');
    }

    public function test_only_the_heads_cash_moves(): void
    {
        $this->autoEntry(100);

        $this->assertEqualsWithDelta(9900, (float) $this->head->fresh()->rak_cash_balance, 0.001);
        $this->assertEqualsWithDelta(500, (float) $this->user->fresh()->rak_cash_balance, 0.001);
    }

    public function test_it_is_listed_in_the_heads_paid_history_and_not_received(): void
    {
        $id = $this->autoEntry(100);
        $head = $this->head->user_id;

        $out = $this->getJson("/api/v1/cash-txn-details/out-history?head_id={$head}")->assertOk()->json('data.data');
        $this->assertSame([$id], array_column($out, 'txn_id'));

        // Narrowed to the user, as Cash Management does with a user picked.
        $narrowed = $this->getJson("/api/v1/cash-txn-details/out-history?head_id={$head}&cash_user_id={$this->user->user_id}")
            ->assertOk()->json('data.data');
        $this->assertSame([$id], array_column($narrowed, 'txn_id'));

        $in = $this->getJson("/api/v1/cash-txn-details/in-history?head_id={$head}")->assertOk()->json('data.data');
        $this->assertSame([], $in);
    }

    public function test_one_day_action_and_the_dashboard_count_it_as_pay(): void
    {
        $id = $this->autoEntry(100);

        $data = $this->getJson('/api/v1/report/one-day-action')->assertOk()->json('data');
        $row = collect($data['cash']['records'])->firstWhere('txn_id', $id) ?? $data['cash']['records'][0];
        $this->assertSame('AUTO_ENTRY', $row['type']);
        $this->assertSame('OUT', $row['flow']);

        // Stock Type OUT on cash = the Pay group.
        $pay = $this->getJson('/api/v1/report/one-day-action?type=OUT')->assertOk()->json('data');
        $this->assertSame(1, $pay['cash']['total_count']);
        $receive = $this->getJson('/api/v1/report/one-day-action?type=IN')->assertOk()->json('data');
        $this->assertSame(0, $receive['cash']['total_count']);

        $today = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.today.cash');
        $this->assertSame(1, $today['out']['entries']);
        $this->assertEqualsWithDelta(100, $today['out']['amount'], 0.001);
        $this->assertSame(0, $today['in']['entries']);
    }

    public function test_the_cash_transactions_report_shows_the_heads_balance(): void
    {
        $this->autoEntry(100);

        $row = $this->getJson('/api/v1/report/cash-transactions-obcb?type=EXPENSE,AUTO_ENTRY')
            ->assertOk()->json('parameters.content.0');

        // The head's cash: 10,000 before, 9,900 after (it used to show the user's).
        $this->assertEqualsWithDelta(10000, $row['opening_balance'], 0.001);
        $this->assertEqualsWithDelta(9900, $row['closing_balance'], 0.001);
    }
}
