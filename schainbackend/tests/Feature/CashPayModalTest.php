<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\BankDetail;
use App\Models\CashTxnDetail;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Cash Management's Pay modal as the legacy "Add Expense" (2026-12-19):
 * "Amount Transfer From Head" No only records the amount, and Remainder /
 * Remainder At are saved on the entry and as a note in Reminders.
 */
class CashPayModalTest extends TestCase
{
    use RefreshDatabase;

    protected UserDetail $head;
    protected UserDetail $customer;
    protected BankDetail $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $headRole = Role::create(['role' => 'HEAD']);
        $customerRole = Role::create(['role' => 'CUSTOMER']);

        $this->head = $this->makeUser('pay_head', $headRole->id, '9310000001', 10000, 50000);
        $this->customer = $this->makeUser('pay_customer', $customerRole->id, '9310000002', 1000, 0);
        $this->bank = BankDetail::create($this->bankAttributes());

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
    }

    private function bankAttributes(): array
    {
        $columns = \Illuminate\Support\Facades\Schema::getColumnListing('bank_details');
        $attributes = ['ledger_balance' => 100000];
        foreach (['account_name' => 'Test Account', 'bank_name' => 'Test Bank', 'account_number' => '0001',
            'ifsc_code' => 'TEST0001', 'ifsc' => 'TEST0001', 'branch' => 'Main', 'branch_name' => 'Main',
            'account_no' => '0001', 'is_active' => true] as $column => $value) {
            if (in_array($column, $columns, true)) {
                $attributes[$column] = $value;
            }
        }
        return $attributes;
    }

    private function makeUser(string $userName, int $roleId, string $phone, float $cash, float $rtgs): UserDetail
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
            'rak_rtgs_balance' => $rtgs,
        ]);
    }

    private function pay(array $extra = [])
    {
        return $this->post('/api/v1/cash-txn-details/out', [
            'sender_id' => $this->head->user_id,
            'recipient_id' => $this->customer->user_id,
            'amount' => 700,
            'payment_method' => 'CASH_ON_HAND',
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    private function assertBalancesUntouched(): void
    {
        $this->assertEqualsWithDelta(10000, (float) $this->head->fresh()->rak_cash_balance, 0.001);
        $this->assertEqualsWithDelta(50000, (float) $this->head->fresh()->rak_rtgs_balance, 0.001);
        $this->assertEqualsWithDelta(1000, (float) $this->customer->fresh()->rak_cash_balance, 0.001);
        $this->assertEqualsWithDelta(0, (float) $this->customer->fresh()->rak_rtgs_balance, 0.001);
        $this->assertEqualsWithDelta(100000, (float) $this->bank->fresh()->ledger_balance, 0.001);
    }

    public function test_no_only_records_the_amount_and_moves_no_balance(): void
    {
        // A source sent anyway is dropped: the modal hides it with No.
        $id = $this->pay([
            'amnt_transfer_from_head' => '0',
            'payment_method' => 'BANK',
            'bank_account_id' => $this->bank->bank_id,
        ])->assertCreated()->json('data.txn_id');

        $this->assertBalancesUntouched();

        $txn = CashTxnDetail::findOrFail($id);
        $this->assertFalse($txn->amnt_transfer_from_head);
        $this->assertTrue($txn->isRecordOnly());
        $this->assertSame('EXPENSE', $txn->type);
        $this->assertEqualsWithDelta(700, (float) $txn->amount, 0.001);
        $this->assertSame('CASH_ON_HAND', $txn->payment_method);
        $this->assertNull($txn->bank_account_id);
        foreach (['sender', 'recipient'] as $side) {
            foreach (['cash', 'rtgs'] as $dim) {
                $this->assertEqualsWithDelta(
                    (float) $txn->{"{$side}_opening_{$dim}"},
                    (float) $txn->{"{$side}_closing_{$dim}"},
                    0.001,
                    "{$side} {$dim}: closing must equal opening"
                );
            }
        }

        // Listed like any Pay, marked as recorded only.
        $this->getJson("/api/v1/cash-txn-details/out-history?head_id={$this->head->user_id}")
            ->assertOk()
            ->assertJsonPath('data.data.0.txn_id', $id)
            ->assertJsonPath('data.data.0.amnt_transfer_from_head', false);
    }

    public function test_yes_or_no_switch_sent_moves_balances_as_before(): void
    {
        $yes = $this->pay(['amnt_transfer_from_head' => '1'])->assertCreated()->json('data.txn_id');
        $plain = $this->pay()->assertCreated()->json('data.txn_id');

        $this->assertEqualsWithDelta(10000 - 1400, (float) $this->head->fresh()->rak_cash_balance, 0.001);
        $this->assertEqualsWithDelta(1000 + 1400, (float) $this->customer->fresh()->rak_cash_balance, 0.001);
        $this->assertTrue(CashTxnDetail::findOrFail($yes)->amnt_transfer_from_head);
        $this->assertTrue(CashTxnDetail::findOrFail($plain)->amnt_transfer_from_head);

        $this->getJson("/api/v1/cash-txn-details/out-history?head_id={$this->head->user_id}")
            ->assertOk()
            ->assertJsonPath('data.data.0.amnt_transfer_from_head', true);
    }

    public function test_receive_does_not_take_the_switch(): void
    {
        $this->post('/api/v1/cash-txn-details/in', [
            'sender_id' => $this->customer->user_id,
            'recipient_id' => $this->head->user_id,
            'amount' => 100,
            'payment_method' => 'CASH_ON_HAND',
            'amnt_transfer_from_head' => '0',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amnt_transfer_from_head');

        $this->assertSame(0, CashTxnDetail::count());
    }

    public function test_remainder_is_saved_on_the_entry_and_as_a_reminder(): void
    {
        $id = $this->pay([
            'remainder' => '  Collect the bill  ',
            'remainder_at' => '2026-12-25',
        ])->assertCreated()->json('data.txn_id');

        $txn = CashTxnDetail::findOrFail($id);
        $this->assertSame('Collect the bill', $txn->remainder);
        $this->assertStringStartsWith('2026-12-25', (string) $txn->remainder_at);

        $reminder = Reminder::sole();
        $this->assertSame($this->head->user_id, (int) $reminder->assign_to);
        $this->assertSame($this->head->user_id, (int) $reminder->added_by);
        $this->assertSame('2026-12-25', $reminder->remainder_at->toDateString());
        $this->assertFalse($reminder->is_completed);
        $this->assertSame("Collect the bill (Pay #{$id}: PAY_HEAD to PAY_CUSTOMER, ₹700.00)", $reminder->description);

        // It is the signed-in user's note, so it shows in their Reminders.
        $this->getJson('/api/v1/reminders')->assertOk()->assertJsonFragment(['id' => $reminder->id]);
    }

    public function test_a_date_alone_still_makes_a_reminder_and_nothing_makes_none(): void
    {
        $id = $this->pay(['remainder_at' => '2026-12-30'])->assertCreated()->json('data.txn_id');
        $this->assertSame("Pay #{$id}: PAY_HEAD to PAY_CUSTOMER, ₹700.00", Reminder::sole()->description);

        $this->pay(['remainder' => '', 'remainder_at' => ''])->assertCreated();
        $this->assertSame(1, Reminder::count());
    }

    public function test_remainder_input_is_checked(): void
    {
        $this->pay(['remainder' => str_repeat('x', 256)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('remainder');
        $this->pay(['remainder_at' => 'not a date'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('remainder_at');

        $this->assertSame(0, CashTxnDetail::count());
        $this->assertSame(0, Reminder::count());
    }

    public function test_editing_a_record_only_entry_still_moves_nothing(): void
    {
        $id = $this->pay(['amnt_transfer_from_head' => '0'])->assertCreated()->json('data.txn_id');

        $this->putJson("/api/v1/cash-txn-details/{$id}", ['amount' => 900, 'remarks' => 'Corrected'])
            ->assertOk()
            ->assertJsonPath('data.amount', '900.00');
        $this->assertBalancesUntouched();
        $txn = CashTxnDetail::findOrFail($id);
        $this->assertEqualsWithDelta(10000, (float) $txn->sender_closing_cash, 0.001);
        $this->assertEqualsWithDelta(1000, (float) $txn->recipient_closing_cash, 0.001);

        // It has no source to switch to the bank.
        $this->putJson("/api/v1/cash-txn-details/{$id}", [
            'payment_method' => 'BANK',
            'bank_account_id' => $this->bank->bank_id,
        ])->assertStatus(422);
        $this->assertBalancesUntouched();
        $this->assertSame('CASH_ON_HAND', $txn->fresh()->payment_method);
    }
}
