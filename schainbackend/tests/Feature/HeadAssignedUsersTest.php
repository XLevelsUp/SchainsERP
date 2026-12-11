<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\CashHeadEmployeeMapping;
use App\Models\HeadEmployeeMapping;
use App\Models\Role;
use App\Models\UserDetail;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Once a head is chosen, a user dropdown offers only that head's assigned
 * users (2026-12-11): GET /user-details?head_id= (app) and
 * /admin/user-details?head_id= (console). module=cash goes by the Cash
 * heads, otherwise by the Head lists. A role filter (?type=) stays within
 * the head and its assigned users too.
 */
class HeadAssignedUsersTest extends TestCase
{
    use RefreshDatabase;

    private UserDetail $head;
    private UserDetail $otherHead;
    private UserDetail $stockCustomer;
    private UserDetail $cashCustomer;
    private UserDetail $strangerCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $headRole = Role::create(['role' => 'HEAD'])->id;
        $customerRole = Role::create(['role' => 'CUSTOMER'])->id;

        $this->head = $this->makeUser('ha_head', $headRole, '9500000001');
        $this->otherHead = $this->makeUser('ha_other', $headRole, '9500000002');
        $this->stockCustomer = $this->makeUser('ha_stock', $customerRole, '9500000003');
        $this->cashCustomer = $this->makeUser('ha_cash', $customerRole, '9500000004');
        $this->strangerCustomer = $this->makeUser('ha_stranger', $customerRole, '9500000005');

        HeadEmployeeMapping::create(['head_id' => $this->head->user_id, 'employee_id' => $this->stockCustomer->user_id]);
        CashHeadEmployeeMapping::create(['head_id' => $this->head->user_id, 'employee_id' => $this->cashCustomer->user_id, 'added_at' => now()]);
        HeadEmployeeMapping::create(['head_id' => $this->otherHead->user_id, 'employee_id' => $this->strangerCustomer->user_id]);
    }

    public function test_the_app_lists_a_chosen_heads_assigned_users_by_module(): void
    {
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));
        $h = $this->head->user_id;

        $this->assertSame([$h, $this->cashCustomer->user_id], $this->ids("/api/v1/user-details?module=cash&head_id={$h}"));
        $this->assertSame([$h, $this->stockCustomer->user_id], $this->ids("/api/v1/user-details?module=stock&head_id={$h}"));
    }

    public function test_a_role_filter_stays_within_the_heads_assigned_users(): void
    {
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        // Before 2026-12-11 this listed every CUSTOMER, the stranger included.
        $this->assertSame([$this->cashCustomer->user_id], $this->ids('/api/v1/user-details?module=cash&type=CUSTOMER'));
        $this->assertSame([$this->stockCustomer->user_id], $this->ids("/api/v1/user-details?type=CUSTOMER&head_id={$this->head->user_id}"));
    }

    public function test_the_console_lists_a_chosen_heads_assigned_users(): void
    {
        $admin = Admin::create([
            'name' => 'Admin', 'user_name' => 'ha_admin',
            'password_hash' => 'x', 'special_password_hash' => 'y', 'is_active' => true,
        ]);
        Passport::actingAs($admin, [AdminAccess::SCOPE], 'admin');

        $this->assertSame(
            [$this->otherHead->user_id, $this->strangerCustomer->user_id],
            $this->ids("/api/v1/admin/user-details?head_id={$this->otherHead->user_id}"),
        );
        // No head chosen: everyone, as before.
        $this->assertCount(5, $this->ids('/api/v1/admin/user-details'));
    }

    private function ids(string $url): array
    {
        $ids = array_column($this->getJson($url)->assertOk()->json('data'), 'id');
        sort($ids);

        return $ids;
    }

    private function makeUser(string $userName, int $roleId, string $phone): UserDetail
    {
        return UserDetail::create([
            'name' => $userName, 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ]);
    }
}
