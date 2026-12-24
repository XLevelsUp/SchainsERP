<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\Item;
use App\Models\Role;
use App\Models\UserDetail;
use App\Models\UsersItemsMapping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * A head does not carry an entry's wastage on their own grams balance; the
 * other party does. The roles are created in RoleSeeder's order, so CUSTOMER
 * is id 1 and HEAD id 3: the old `role_id != 1` check got this backwards.
 */
class StockWastageBalanceTest extends TestCase
{
    use RefreshDatabase;

    private UserDetail $head;
    private UserDetail $customer;
    private UserDetail $employee;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['role' => 'CUSTOMER']); // id 1
        Role::create(['role' => 'EMPLOYEE']); // id 2
        Role::create(['role' => 'HEAD']);     // id 3

        $this->item = Item::create([
            'item_name' => 'GOLD',
            'is_active' => true,
            'default_touch' => 92,
            'item_touch' => 92,
            'is_need_fitem_shown' => false,
            'is_barcode' => false,
            'is_no_barcode' => true,
        ]);

        $this->head = $this->makeUser('zz_head', 3);
        $this->customer = $this->makeUser('zz_customer', 1);
        $this->employee = $this->makeUser('zz_employee', 2);

        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
    }

    private function makeUser(string $userName, int $roleId): UserDetail
    {
        $user = UserDetail::create([
            'name' => $userName,
            'user_name' => $userName,
            'password_hash' => 'dummy',
            'address' => '-',
            'signature' => '-',
            'code' => '-',
            'phone_no' => (string) random_int(6000000000, 9999999999),
            'remarks' => '-',
            'proff' => '-',
            'role_id' => $roleId,
            'mailing_name' => $userName,
            'category_name' => 'BOTH',
            'system_id' => 'SYS_' . $userName,
            'is_customerfitem_cal_enabled' => false,
            'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true,
            'is_delete' => false,
            'is_billable' => true,
            'grams_grand_total' => 1000,
            'purity_grand_total' => 920,
            'rak_cash_balance' => 0,
        ]);

        UsersItemsMapping::create([
            'user_id' => $user->user_id,
            'item_id' => $this->item->item_id,
            'item_grams_total' => 1000,
            'item_purity_total' => 920,
            'is_primary' => 1,
        ]);

        return $user;
    }

    /**
     * 50 g at 92 touch with 10% wastage: wastage 5 g.
     * Stock Out purity (legacy, 2026-12-24): (50 + 5) × 92 ÷ 100 = 50.6.
     * Stock In purity (legacy too, 2026-12-24): the same 50.6.
     */
    private function payload(UserDetail $from, UserDetail $to): array
    {
        return [
            'given_by' => $from->user_id,
            'given_to' => $to->user_id,
            'items' => [[
                'item_id' => $this->item->item_id,
                'grams' => 50,
                'touch' => 92,
                'waste_total' => 10,
            ]],
        ];
    }

    private function assertBalance(UserDetail $user, string $grams, string $purity): void
    {
        $user->refresh();
        $this->assertSame($grams, number_format((float) $user->grams_grand_total, 4, '.', ''), "{$user->user_name} grand grams");
        $this->assertSame($purity, number_format((float) $user->purity_grand_total, 4, '.', ''), "{$user->user_name} grand purity");

        $mapping = UsersItemsMapping::where('user_id', $user->user_id)->where('item_id', $this->item->item_id)->firstOrFail();
        $this->assertSame($grams, number_format((float) $mapping->item_grams_total, 4, '.', ''), "{$user->user_name} item grams");
        $this->assertSame($purity, number_format((float) $mapping->item_purity_total, 4, '.', ''), "{$user->user_name} item purity");
    }

    public function test_stock_out_from_head_puts_wastage_on_the_customer_only(): void
    {
        $this->postJson('/api/v1/stock/out', $this->payload($this->head, $this->customer))->assertStatus(201);

        $this->assertBalance($this->head, '950.0000', '869.4000');      // 50 g out, no wastage
        $this->assertBalance($this->customer, '1055.0000', '970.6000'); // 50 g + 5 g wastage in
    }

    public function test_stock_in_to_head_takes_wastage_from_the_customer_only(): void
    {
        $this->postJson('/api/v1/stock/in', $this->payload($this->customer, $this->head))->assertStatus(201);

        $this->assertBalance($this->customer, '945.0000', '869.4000'); // 50 g + 5 g wastage out
        $this->assertBalance($this->head, '1050.0000', '970.6000');    // 50 g in, no wastage
    }

    public function test_both_parties_carry_wastage_when_neither_is_a_head(): void
    {
        $this->postJson('/api/v1/stock/out', $this->payload($this->employee, $this->customer))->assertStatus(201);

        $this->assertBalance($this->employee, '945.0000', '869.4000');
        $this->assertBalance($this->customer, '1055.0000', '970.6000');
    }

    public function test_stock_in_between_non_heads_puts_wastage_on_both(): void
    {
        $this->postJson('/api/v1/stock/in', $this->payload($this->employee, $this->customer))->assertStatus(201);

        $this->assertBalance($this->employee, '945.0000', '869.4000');
        $this->assertBalance($this->customer, '1055.0000', '970.6000');
    }

    public function test_neither_head_carries_wastage_between_two_heads(): void
    {
        $otherHead = $this->makeUser('zz_head_two', 3);

        // Checked after each leg. Both legs use the legacy purity rule
        // (50.6, 2026-12-24), so grams and purity net out.
        $this->postJson('/api/v1/stock/out', $this->payload($this->head, $otherHead))->assertStatus(201);
        $this->assertBalance($this->head, '950.0000', '869.4000');
        $this->assertBalance($otherHead, '1050.0000', '970.6000');

        $this->postJson('/api/v1/stock/in', $this->payload($otherHead, $this->head))->assertStatus(201);
        $this->assertBalance($otherHead, '1000.0000', '920.0000');
        $this->assertBalance($this->head, '1000.0000', '920.0000');
    }

    /**
     * Role ids differ between databases, so the head is found by its role's
     * name. Here HEAD is id 2: both `role_id != 1` (the old check) and a
     * `role_id != 3` "fix" would put the wastage on this head.
     */
    public function test_the_head_is_found_by_role_name_whatever_its_id(): void
    {
        Role::whereKey(2)->update(['role' => 'HEAD']);
        Role::whereKey(3)->update(['role' => 'EMPLOYEE']);
        $headById2 = $this->employee;   // role_id 2, now HEAD
        $employeeById3 = $this->head;   // role_id 3, now EMPLOYEE
        Passport::actingAs(AuthUser::findOrFail($headById2->user_id));

        $this->postJson('/api/v1/stock/out', $this->payload($headById2, $this->customer))->assertStatus(201);
        $this->assertBalance($headById2, '950.0000', '869.4000');
        $this->assertBalance($this->customer, '1055.0000', '970.6000');

        $this->postJson('/api/v1/stock/in', $this->payload($employeeById3, $headById2))->assertStatus(201);
        $this->assertBalance($employeeById3, '945.0000', '869.4000');
        $this->assertBalance($headById2, '1000.0000', '920.0000');
    }
}
