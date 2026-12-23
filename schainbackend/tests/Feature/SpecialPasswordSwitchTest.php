<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\Role;
use App\Models\UserDetail;
use App\Support\SpecialPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * The special password switch (2026-12-23, for development):
 * SPECIAL_PASSWORD_ENABLED=false turns off both checks (console
 * `special.password`, app `company.password`), and every API response tells
 * the frontend in X-Special-Password-Required. Production always asks.
 */
class SpecialPasswordSwitchTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private function signInToApp(): void
    {
        $role = Role::create(['role' => 'HEAD']);
        $user = UserDetail::create([
            'name' => 'ZZ_SWITCH', 'user_name' => 'zz_switch', 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => '9730000001', 'proff' => '-',
            'role_id' => $role->id, 'mailing_name' => 'zz_switch', 'category_name' => 'BOTH',
            'system_id' => 'SYS_ZZ_SWITCH',
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ]);
        Passport::actingAs(AuthUser::findOrFail($user->user_id));
    }

    public function test_switched_on_both_checks_ask_and_the_header_says_so(): void
    {
        config(['app.special_password_enabled' => true]);
        $this->makeAdmin('zz_switch_admin');

        $this->signInToApp();
        $this->postJson('/api/v1/company/verify-password')
            ->assertStatus(422)
            ->assertHeader(SpecialPassword::REQUIRED_HEADER, '1');

        $this->signInToAdminConsoleAs($this->makeAdmin('zz_switch_console'));
        $this->postJson('/api/v1/admin/company/verify-password')
            ->assertStatus(422)
            ->assertHeader(SpecialPassword::REQUIRED_HEADER, '1');
    }

    public function test_switched_off_neither_check_asks_and_the_header_says_so(): void
    {
        config(['app.special_password_enabled' => false]);

        $this->signInToApp();
        $this->postJson('/api/v1/company/verify-password')
            ->assertOk()
            ->assertHeader(SpecialPassword::REQUIRED_HEADER, '0');

        $this->signInToAdminConsoleAs($this->makeAdmin('zz_switch_console'));
        $this->postJson('/api/v1/admin/company/verify-password')
            ->assertOk()
            ->assertHeader(SpecialPassword::REQUIRED_HEADER, '0');
    }

    public function test_a_production_server_always_asks(): void
    {
        config(['app.special_password_enabled' => false]);
        $this->app['env'] = 'production';

        $this->assertTrue(SpecialPassword::enabled());
    }

    public function test_a_cross_origin_frontend_may_read_the_header(): void
    {
        $this->assertContains(SpecialPassword::REQUIRED_HEADER, config('cors.exposed_headers'));
    }
}
