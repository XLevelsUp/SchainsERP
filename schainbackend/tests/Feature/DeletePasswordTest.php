<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\BankDetail;
use App\Models\CustomerTouch;
use App\Models\Item;
use App\Models\PhoneBook;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Every delete asks for a password (2026-12-08): in the app the signed-in
 * user's own login password (`current_password`), in the console the admin's
 * special password. Per-day salary is whole rupees.
 */
class DeletePasswordTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    protected Admin $admin;
    protected UserDetail $head;
    protected Role $headRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->headRole = Role::create(['role' => 'HEAD']);
        $this->head = UserDetail::create([
            'name' => 'Head A', 'user_name' => 'head_a', 'password_hash' => Hash::make(' head pass ₹ '),
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => '9600000001', 'proff' => '-',
            'role_id' => $this->headRole->id, 'mailing_name' => 'head_a', 'category_name' => 'BOTH', 'system_id' => 'SYS_head_a',
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ]);
        $this->admin = $this->makeAdmin();
    }

    /** No delete route may be added without a password check. */
    public function test_every_delete_route_asks_for_a_password(): void
    {
        $unguarded = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!in_array('DELETE', $route->methods(), true) || !str_starts_with($uri, 'api/') || str_contains($uri, 'column-preferences')) {
                continue;
            }
            $required = str_starts_with($uri, 'api/v1/admin/') ? 'special.password' : 'login.password';
            if (!in_array($required, $route->gatherMiddleware(), true)) {
                $unguarded[] = $uri;
            }
        }

        $this->assertSame([], $unguarded);
    }

    public function test_an_app_delete_needs_the_users_own_login_password(): void
    {
        $bank = BankDetail::create(['account_name' => 'zz bank', 'account_number' => '1', 'bank_name' => 'zz', 'ifsc_code' => 'zz', 'is_active' => true]);
        $url = '/api/v1/bank-details/' . $bank->getKey();
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        $this->deleteJson($url)->assertStatus(422)->assertJsonValidationErrors(['current_password']);
        $this->deleteJson($url, ['current_password' => 'head pass'])->assertStatus(422)
            ->assertJsonPath('errors.current_password.0', 'The password is incorrect.');
        // The admin's special password is not the user's password.
        $this->deleteJson($url, ['current_password' => $this->adminSpecialPassword])->assertStatus(422);
        $this->assertNotNull($bank->fresh());

        // Spaces and non-Latin characters are compared exactly as typed.
        $this->deleteJson($url, ['current_password' => ' head pass ₹ '])->assertOk();
    }

    public function test_five_wrong_login_passwords_lock_the_check(): void
    {
        $touch = CustomerTouch::create(['item_name' => 'zz', 'is_active' => true, 'added_at' => now()]);
        $url = '/api/v1/customer-touch/' . $touch->getKey();
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        for ($i = 0; $i < 5; $i++) {
            $this->deleteJson($url, ['current_password' => 'wrong'])->assertStatus(422);
        }
        $this->deleteJson($url, ['current_password' => ' head pass ₹ '])->assertStatus(429);
        $this->assertNotNull($touch->fresh());
    }

    public function test_console_deletes_need_the_special_password(): void
    {
        $item = Item::create(['item_name' => 'OLD']);
        $touch = CustomerTouch::create(['item_name' => 'zz', 'is_active' => true, 'added_at' => now()]);
        $contact = PhoneBook::create(['name' => 'zz', 'phone_no' => '9000000000', 'role_id' => $this->headRole->id]);
        $this->signInToAdminConsoleAs($this->admin);

        foreach (["items/{$item->getKey()}", "customer-touch/{$touch->getKey()}", "phone-book/{$contact->getKey()}"] as $path) {
            $this->deleteJson("/api/v1/admin/{$path}")->assertStatus(422)->assertJsonValidationErrors(['special_password']);
            $this->deleteJson("/api/v1/admin/{$path}", [], $this->withSpecialPassword('wrong'))->assertStatus(422);
        }
        $this->assertNotNull($item->fresh());
        $this->assertNotNull($touch->fresh());
        $this->assertNotNull($contact->fresh());

        foreach (["items/{$item->getKey()}", "customer-touch/{$touch->getKey()}", "phone-book/{$contact->getKey()}"] as $path) {
            $this->deleteJson("/api/v1/admin/{$path}", [], $this->withSpecialPassword())->assertOk();
        }
    }

    public function test_per_day_salary_is_whole_rupees(): void
    {
        $this->signInToAdminConsoleAs($this->admin);
        $url = '/api/v1/admin/user-details/' . $this->head->user_id;

        $this->putJson($url, ['per_day_salary' => '650.50'])->assertStatus(422)
            ->assertJsonPath('errors.per_day_salary.0', 'Per day salary must be in whole rupees, with no decimals.');

        $this->putJson($url, ['per_day_salary' => '650'])->assertOk();
        $this->assertEquals(650, $this->head->fresh()->per_day_salary);
    }
}
