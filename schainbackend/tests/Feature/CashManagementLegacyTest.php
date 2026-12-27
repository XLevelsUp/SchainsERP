<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\CashTxnDetail;
use App\Models\HeadEmployeeMapping;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Cash Management as the legacy screen (2026-12-26): the Out / In lists
 * carry their whole total and the date and time, a hidden pair leaves them,
 * the Hide pair rules, the HEAD role lists a head's linked heads, and each
 * user's "D 21-Dec" is the latest cash entry.
 */
class CashManagementLegacyTest extends TestCase
{
    use RefreshDatabase;

    protected UserDetail $head;
    protected UserDetail $otherHead;
    protected UserDetail $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $headRole = Role::create(['role' => 'HEAD']);
        $customerRole = Role::create(['role' => 'CUSTOMER']);

        $this->head = $this->makeUser('cm_head', $headRole->id, '9320000001', 10000);
        $this->otherHead = $this->makeUser('cm_head2', $headRole->id, '9320000002', 5000);
        $this->customer = $this->makeUser('cm_customer', $customerRole->id, '9320000003', 1000);

        HeadEmployeeMapping::create(['head_id' => $this->head->user_id, 'employee_id' => $this->customer->user_id]);
        // A Head user: the link to another head lives in the same mappings.
        HeadEmployeeMapping::create(['head_id' => $this->head->user_id, 'employee_id' => $this->otherHead->user_id]);

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
    }

    private function makeUser(string $userName, int $roleId, string $phone, float $cash): UserDetail
    {
        return UserDetail::create([
            'name' => strtoupper($userName),
            'user_name' => $userName,
            'password_hash' => 'dummy',
            'address' => 'Test',
            'signature' => '-',
            'code' => '-',
            'phone_no' => $phone,
            'proff' => '-',
            'role_id' => $roleId,
            'mailing_name' => $userName,
            'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false,
            'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true,
            'is_delete' => false,
            'is_billable' => true,
            'rak_cash_balance' => $cash,
            'rak_rtgs_balance' => 0,
        ]);
    }

    private function pay(float $amount): int
    {
        return (int) $this->postJson('/api/v1/cash-txn-details/out', [
            'sender_id' => $this->head->user_id,
            'recipient_id' => $this->customer->user_id,
            'amount' => $amount,
            'payment_method' => 'CASH_ON_HAND',
        ])->assertCreated()->json('data.txn_id');
    }

    private function receive(float $amount): int
    {
        return (int) $this->postJson('/api/v1/cash-txn-details/in', [
            'sender_id' => $this->customer->user_id,
            'recipient_id' => $this->head->user_id,
            'amount' => $amount,
            'payment_method' => 'CASH_ON_HAND',
        ])->assertCreated()->json('data.txn_id');
    }

    private function history(string $side): array
    {
        return $this->getJson("/api/v1/cash-txn-details/{$side}-history?head_id={$this->head->user_id}&cash_user_id={$this->customer->user_id}&per_page=10")
            ->assertOk()->json('data');
    }

    public function test_the_lists_carry_their_whole_total_and_the_time(): void
    {
        $this->pay(700);
        $this->receive(700);
        $this->receive(300.5);

        $out = $this->history('out');
        $in = $this->history('in');
        $this->assertSame('700.00', $out['meta']['total_amount']);
        $this->assertSame('1000.50', $in['meta']['total_amount']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $in['data'][0]['added_at']);

        // The total covers every page, not the one listed.
        $page = $this->getJson("/api/v1/cash-txn-details/in-history?head_id={$this->head->user_id}&per_page=1")->assertOk()->json('data');
        $this->assertCount(1, $page['data']);
        $this->assertSame('1000.50', $page['meta']['total_amount']);
    }

    public function test_a_pair_of_the_same_amount_is_hidden_from_both_lists(): void
    {
        $out = $this->pay(700);
        $in = $this->receive(700);
        $small = $this->receive(300);

        $this->postJson('/api/v1/cash-txn-details/hide-pair', ['in_id' => $small, 'out_id' => $out])
            ->assertStatus(422)->assertJsonPath('message', 'Amount mismatched.');

        $this->postJson('/api/v1/cash-txn-details/hide-pair', ['in_id' => $in, 'out_id' => $out])
            ->assertOk()->assertJsonPath('data.in_id', $in);

        $this->assertTrue((bool) CashTxnDetail::findOrFail($in)->is_hide);
        $this->assertTrue((bool) CashTxnDetail::findOrFail($out)->is_hide);
        // No balance moves: the head keeps what the two entries left it with.
        $this->assertEqualsWithDelta(10000 - 700 + 700 + 300, (float) $this->head->fresh()->rak_cash_balance, 0.001);

        $outList = $this->history('out');
        $inList = $this->history('in');
        $this->assertCount(0, $outList['data']);
        $this->assertSame('0.00', $outList['meta']['total_amount']);
        $this->assertSame([$small], array_column($inList['data'], 'txn_id'));
        $this->assertSame('300.00', $inList['meta']['total_amount']);

        // Twice: refused.
        $this->postJson('/api/v1/cash-txn-details/hide-pair', ['in_id' => $in, 'out_id' => $out])->assertStatus(422);
    }

    public function test_hide_pair_refuses_the_wrong_sides_and_other_heads(): void
    {
        $out = $this->pay(500);
        $in = $this->receive(500);

        // Sides swapped: the In id must be an In entry.
        $this->postJson('/api/v1/cash-txn-details/hide-pair', ['in_id' => $out, 'out_id' => $in])
            ->assertStatus(422)->assertJsonValidationErrors('in_id');

        // Another head's Out entry of the same amount.
        $foreign = CashTxnDetail::create([
            'sender_id' => $this->otherHead->user_id,
            'recipient_id' => $this->customer->user_id,
            'type' => 'EXPENSE',
            'amount' => 500,
            'payment_method' => 'CASH_ON_HAND',
            'added_by' => $this->otherHead->user_id,
        ]);
        $this->postJson('/api/v1/cash-txn-details/hide-pair', ['in_id' => $in, 'out_id' => $foreign->txn_id])
            ->assertStatus(422)->assertJsonValidationErrors('out_id');

        // Someone who can't act as head can't hide.
        Passport::actingAs(AuthUser::findOrFail($this->customer->user_id));
        $this->postJson('/api/v1/cash-txn-details/hide-pair', ['in_id' => $in, 'out_id' => $out])->assertForbidden();
        $this->assertFalse((bool) CashTxnDetail::findOrFail($in)->is_hide);
    }

    public function test_the_head_role_lists_a_chosen_heads_linked_heads(): void
    {
        $h = $this->head->user_id;
        $ids = collect($this->getJson("/api/v1/user-details?module=cash&type=HEAD&head_id={$h}")->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();

        // The head itself (the page leaves it out) and the head it links to.
        $this->assertSame(collect([$h, $this->otherHead->user_id])->sort()->values()->all(), $ids);
    }

    public function test_each_user_carries_its_latest_cash_entry_date(): void
    {
        $this->pay(100);
        $rows = collect($this->getJson("/api/v1/user-details?module=cash&head_id={$this->head->user_id}")->assertOk()->json('data'))
            ->keyBy('id');

        $this->assertNotNull($rows[$this->customer->user_id]['last_cash_txn_date']);
        $this->assertNotNull($rows[$this->head->user_id]['last_cash_txn_date']);
        $this->assertNull($rows[$this->otherHead->user_id]['last_cash_txn_date']);
    }
}
