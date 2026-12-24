<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\HeadEmployeeMapping;
use App\Models\Item;
use App\Models\PhoneBook;
use App\Models\Role;
use App\Models\UserDetail;
use App\Models\UsersItemsMapping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Add User on the Stocks page (agreed 2026-12-24): role, name, phone and
 * Head lists; the signed-in head is always one of the heads; ADMIN and HEAD
 * can't be picked; no sign-in (random password); the role's profile
 * defaults apply; added to the Phone Book.
 */
class QuickAddUserTest extends TestCase
{
    use RefreshDatabase;

    protected Role $headRole;
    protected Role $salaryRole;
    protected Role $customerRole;
    protected UserDetail $head;
    protected UserDetail $otherHead;
    protected UserDetail $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->headRole = Role::create(['role' => 'HEAD']);
        $this->salaryRole = Role::create(['role' => 'SALARY']);
        $this->customerRole = Role::create(['role' => 'CUSTOMER']);
        Role::create(['role' => 'ADMIN']);
        Item::create(['item_name' => 'GOLD', 'item_touch' => 0, 'is_active' => true]);

        $this->head = $this->makeUser('head_a', $this->headRole->id, '9500000001');
        $this->otherHead = $this->makeUser('head_b', $this->headRole->id, '9500000002');
        $this->customer = $this->makeUser('cust_a', $this->customerRole->id, '9500000003');
    }

    private function makeUser(string $userName, int $roleId, string $phone): UserDetail
    {
        return UserDetail::create([
            'name' => $userName, 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => $roleId,
            'mailing_name' => $userName, 'category_name' => 'BOTH', 'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ]);
    }

    private function add(array $body)
    {
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        return $this->postJson('/api/v1/user-details/quick-add', $body);
    }

    public function test_a_head_adds_a_user_with_four_fields_and_the_profile_defaults(): void
    {
        $response = $this->add([
            'role_id' => $this->salaryRole->id,
            'name' => 'Ravi',
            'phone_no' => '9600000001',
            'head_ids' => [$this->otherHead->user_id],
        ]);

        $response->assertCreated()->assertJsonPath('data.user.name', 'Ravi');
        $user = UserDetail::where('user_name', 'Ravi')->firstOrFail();

        // SALARY's profile: GRAMS, salary person, joining today, GOLD primary.
        $this->assertSame('GRAMS', $user->category_name);
        $this->assertTrue((bool) $user->is_salary_person);
        $this->assertSame(now()->toDateString(), substr((string) $user->joining_date, 0, 10));
        $this->assertTrue(UsersItemsMapping::where('user_id', $user->user_id)->where('is_primary', 1)->exists());

        // The signed-in head is added to the chosen heads.
        $heads = HeadEmployeeMapping::where('employee_id', $user->user_id)->pluck('head_id')->sort()->values()->all();
        $this->assertSame([$this->head->user_id, $this->otherHead->user_id], $heads);

        // No sign-in: the password isn't anything typed.
        $this->assertNotEmpty($user->password_hash);
        $this->assertTrue(PhoneBook::where('phone_no', '9600000001')->exists());
    }

    public function test_admin_and_head_roles_are_refused(): void
    {
        foreach (['HEAD', 'ADMIN'] as $name) {
            $role = Role::where('role', $name)->firstOrFail();
            $this->add([
                'role_id' => $role->id, 'name' => "X {$name}", 'phone_no' => '9600000009',
                'head_ids' => [$this->head->user_id],
            ])->assertStatus(422)->assertJsonValidationErrors('role_id');
        }
    }

    public function test_heads_must_be_head_users_and_the_fields_are_required(): void
    {
        $this->add([
            'role_id' => $this->customerRole->id, 'name' => 'Y', 'phone_no' => '9600000002',
            'head_ids' => [$this->customer->user_id],
        ])->assertStatus(422)->assertJsonValidationErrors('head_ids.0');

        $this->add([])->assertStatus(422)->assertJsonValidationErrors(['role_id', 'name', 'phone_no', 'head_ids']);

        // A taken phone or name is refused on the field that was typed.
        $this->add([
            'role_id' => $this->customerRole->id, 'name' => 'cust_a', 'phone_no' => '9500000003',
            'head_ids' => [$this->head->user_id],
        ])->assertStatus(422)->assertJsonValidationErrors(['name', 'phone_no']);
    }

    public function test_a_user_without_head_rights_is_refused(): void
    {
        Passport::actingAs(AuthUser::findOrFail($this->customer->user_id));

        $this->postJson('/api/v1/user-details/quick-add', [
            'role_id' => $this->customerRole->id, 'name' => 'Z', 'phone_no' => '9600000003',
            'head_ids' => [$this->head->user_id],
        ])->assertStatus(403);
    }
}
