<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\CashTxnDetail;
use App\Models\Role;
use App\Models\UserDetail;
use App\Support\CashActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Cash Management's buttons per role (agreed 2026-12-19): SALARY starts on
 * PAY and RECEIVE only, every other role on all seven; the console's Roles
 * page changes them (no special password, audited), the cash user list
 * carries each user's buttons, and the save endpoints refuse the rest from
 * any screen.
 */
class CashActionsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    protected Role $headRole;
    protected Role $customerRole;
    protected Role $salaryRole;
    protected UserDetail $head;
    protected UserDetail $customer;
    protected UserDetail $salary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->headRole = Role::create(['role' => 'HEAD']);
        $this->customerRole = Role::create(['role' => 'CUSTOMER']);
        $this->salaryRole = Role::create(['role' => 'SALARY']);

        $this->head = $this->makeUser('ca_head', $this->headRole->id, '9320000001', 10000);
        $this->head->update(['is_cash_mngmt_need_to_shown' => true]);
        $this->customer = $this->makeUser('ca_customer', $this->customerRole->id, '9320000002', 1000);
        $this->salary = $this->makeUser('ca_salary', $this->salaryRole->id, '9320000003', 0);

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
    }

    private function makeUser(string $userName, int $roleId, string $phone, float $cash): UserDetail
    {
        return UserDetail::create([
            'name' => strtoupper($userName),
            'user_name' => $userName,
            'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => $roleId,
            'mailing_name' => $userName, 'category_name' => 'BOTH', 'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => $cash, 'rak_rtgs_balance' => 0,
        ]);
    }

    private function refusal(string $label, string $role): string
    {
        return "{$label} isn't allowed for {$role} users. Their role's Cash Management buttons are set in the admin console (Roles).";
    }

    private function pay(array $party)
    {
        return $this->postJson('/api/v1/cash-txn-details/out', [
            'sender_id' => $this->head->user_id,
            'amount' => 100,
            'payment_method' => 'CASH_ON_HAND',
            ...$party,
        ]);
    }

    private function receive(int $from)
    {
        return $this->postJson('/api/v1/cash-txn-details/in', [
            'sender_id' => $from,
            'recipient_id' => $this->head->user_id,
            'amount' => 100,
            'payment_method' => 'CASH_ON_HAND',
        ]);
    }

    public function test_starting_values_follow_the_role_name(): void
    {
        $this->assertSame([CashActions::PAY, CashActions::RECEIVE], CashActions::forRole($this->salaryRole));
        $this->assertSame(CashActions::ALL, CashActions::forRole($this->customerRole));
        $this->assertSame(CashActions::ALL, CashActions::forRole($this->headRole));
        $this->assertSame(CashActions::ALL, CashActions::forRole(Role::create(['role' => 'CHIT'])));
        $this->assertSame(CashActions::ALL, CashActions::forRole(null));

        // A saved list wins, in button order; an empty one means no buttons.
        $this->salaryRole->update(['cash_actions' => [CashActions::AUTO_ENTRY, CashActions::PAY]]);
        $this->assertSame([CashActions::PAY, CashActions::AUTO_ENTRY], CashActions::forRole($this->salaryRole->fresh()));
        $this->customerRole->update(['cash_actions' => []]);
        $this->assertSame([], CashActions::forRole($this->customerRole->fresh()));

        // Every serialized role carries what it allows.
        $this->assertSame([], $this->customerRole->fresh()->toArray()['allowed_cash_actions']);
        $this->assertSame(CashActions::ALL, $this->headRole->fresh()->toArray()['allowed_cash_actions']);
    }

    public function test_the_console_sets_a_roles_buttons_without_the_special_password_and_audits_it(): void
    {
        $admin = $this->makeAdmin();
        $this->signInToAdminConsoleAs($admin);

        $this->putJson("/api/v1/admin/roles/{$this->salaryRole->id}/cash-actions", [
            'cash_actions' => ['RECEIVE', 'SALE_GOLD', 'PAY'],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Cash Management buttons for SALARY saved.')
            ->assertJsonPath('data.id', $this->salaryRole->id)
            ->assertJsonPath('data.cash_actions', ['PAY', 'RECEIVE', 'SALE_GOLD'])
            ->assertJsonPath('data.allowed_cash_actions', ['PAY', 'RECEIVE', 'SALE_GOLD']);

        $this->assertSame(['PAY', 'RECEIVE', 'SALE_GOLD'], $this->salaryRole->fresh()->cash_actions);
        $this->assertDatabaseHas('system_logs', [
            'module' => 'ADMIN',
            'action' => 'ROLE_CASH_ACTIONS_CHANGE',
            'admin_id' => $admin->id,
            'reference_table' => 'roles',
            'reference_id' => $this->salaryRole->id,
        ]);

        // PATCH works too, and an empty list switches every button off.
        $this->patchJson("/api/v1/admin/roles/{$this->customerRole->id}/cash-actions", ['cash_actions' => []])
            ->assertOk()
            ->assertJsonPath('data.allowed_cash_actions', []);

        // The roles list shows them.
        $roles = collect($this->getJson('/api/v1/admin/roles')->assertOk()->json('data'))->keyBy('role');
        $this->assertSame(['PAY', 'RECEIVE', 'SALE_GOLD'], $roles['SALARY']['allowed_cash_actions']);
        $this->assertSame(CashActions::ALL, $roles['HEAD']['allowed_cash_actions']);
        $this->assertNull($roles['HEAD']['cash_actions']);
    }

    public function test_the_console_refuses_bad_input_and_unknown_roles(): void
    {
        $this->signInToAdminConsoleAs($this->makeAdmin());
        $url = "/api/v1/admin/roles/{$this->salaryRole->id}/cash-actions";

        $this->putJson($url, [])->assertStatus(422)->assertJsonValidationErrors('cash_actions');
        $this->putJson($url, ['cash_actions' => 'PAY'])->assertStatus(422)->assertJsonValidationErrors('cash_actions');
        $this->putJson($url, ['cash_actions' => ['PAY', 'FLY']])->assertStatus(422)
            ->assertJsonValidationErrors(['cash_actions.1' => 'Unknown Cash Management action.']);
        $this->putJson($url, ['cash_actions' => ['PAY', 'PAY']])->assertStatus(422)->assertJsonValidationErrors('cash_actions.0');
        $this->putJson('/api/v1/admin/roles/999999/cash-actions', ['cash_actions' => ['PAY']])->assertStatus(404);

        $this->assertNull($this->salaryRole->fresh()->cash_actions);
    }

    public function test_app_tokens_cannot_change_a_roles_buttons(): void
    {
        $this->putJson("/api/v1/admin/roles/{$this->salaryRole->id}/cash-actions", ['cash_actions' => ['PAY']])
            ->assertStatus(401);

        $this->assertNull($this->salaryRole->fresh()->cash_actions);
    }

    public function test_the_cash_user_list_carries_each_users_buttons(): void
    {
        $users = collect($this->getJson('/api/v1/user-details?module=cash&all=1')->assertOk()->json('data'))
            ->keyBy('id');

        $this->assertSame(['PAY', 'RECEIVE'], $users[$this->salary->user_id]['cash_actions']);
        $this->assertSame(CashActions::ALL, $users[$this->customer->user_id]['cash_actions']);
        $this->assertSame(CashActions::ALL, $users[$this->head->user_id]['cash_actions']);
    }

    // The Stocks page's CASH OUT / CASH IN follow the role too (2026-12-24).
    public function test_the_stock_user_list_carries_each_users_buttons(): void
    {
        $users = collect($this->getJson('/api/v1/user-details?module=stock&all=1')->assertOk()->json('data'))
            ->keyBy('id');

        $this->assertSame(['PAY', 'RECEIVE'], $users[$this->salary->user_id]['cash_actions']);
        $this->assertSame(CashActions::ALL, $users[$this->customer->user_id]['cash_actions']);
    }

    public function test_a_salary_person_is_refused_everything_but_pay_and_receive(): void
    {
        $id = $this->salary->user_id;

        foreach ([
            ['/api/v1/purchase-gold', 'customer_id', 'Purchase Gold'],
            ['/api/v1/sale-gold', 'customer_id', 'Sale Gold'],
            ['/api/v1/cash-to-gold', 'customer_id', 'Cash To Gold'],
            ['/api/v1/gold-to-cash', 'customer_id', 'Gold To Cash'],
            ['/api/v1/cash-txn-details/auto-entry', 'cash_user_id', 'Auto Entry'],
        ] as [$url, $field, $label]) {
            $this->postJson($url, [$field => $id, 'head_id' => $this->head->user_id])
                ->assertStatus(422)
                ->assertJsonPath('message', $this->refusal($label, 'SALARY'))
                ->assertJsonPath("errors.{$field}.0", $this->refusal($label, 'SALARY'));
        }

        $this->assertSame(0, CashTxnDetail::count());

        // PAY and RECEIVE go through, under either name of the field.
        $this->pay(['recipient_id' => $id])->assertCreated();
        $this->pay(['given_to' => $id])->assertCreated();
        $this->receive($id)->assertCreated();
        $this->assertSame(3, CashTxnDetail::count());

        // The Stocks page's Cash Out is a PAY: past this check, its own validation decides.
        $response = $this->postJson('/api/v1/stock/cash-out', ['given_to' => $id])->assertStatus(422);
        $this->assertStringNotContainsString("isn't allowed", (string) $response->json('message'));
    }

    public function test_a_role_with_pay_switched_off_is_refused_pay_from_every_screen(): void
    {
        $this->customerRole->update(['cash_actions' => [CashActions::RECEIVE]]);
        $id = $this->customer->user_id;
        $message = $this->refusal('PAY', 'CUSTOMER');

        $this->pay(['recipient_id' => $id])->assertStatus(422)->assertJsonPath('errors.recipient_id.0', $message);
        $this->pay(['given_to' => $id])->assertStatus(422)->assertJsonPath('errors.given_to.0', $message);
        $this->postJson('/api/v1/stock/cash-out', ['given_to' => $id, 'amount' => 100])
            ->assertStatus(422)->assertJsonPath('errors.given_to.0', $message);
        $this->assertSame(0, CashTxnDetail::count());
        $this->assertEqualsWithDelta(1000, (float) $this->customer->fresh()->rak_cash_balance, 0.001);

        $this->receive($id)->assertCreated();
        $this->postJson('/api/v1/purchase-gold', ['customer_id' => $id])
            ->assertStatus(422)->assertJsonPath('errors.customer_id.0', $this->refusal('Purchase Gold', 'CUSTOMER'));
    }

    public function test_a_missing_or_unknown_party_is_left_to_the_endpoints_validation(): void
    {
        $this->postJson('/api/v1/purchase-gold', [])->assertStatus(422)
            ->assertJsonValidationErrors('customer_id');
        $this->postJson('/api/v1/purchase-gold', ['customer_id' => 999999])->assertStatus(422)
            ->assertJsonPath('errors.customer_id.0', 'The selected customer does not exist.');
    }
}
