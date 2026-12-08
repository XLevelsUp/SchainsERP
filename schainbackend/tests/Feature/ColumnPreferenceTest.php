<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\ColumnPreference;
use App\Models\Role;
use App\Models\SystemLog;
use App\Models\UserDetail;
use App\Support\ReportCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Column setup of the listing tables (2026-12-08): saved per account, in
 * both realms, and followed by the CSVs the server builds.
 */
class ColumnPreferenceTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private function makeUser(string $userName, string $phone): AuthUser
    {
        $role = Role::firstOrCreate(['role' => 'HEAD']);
        $user = UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => Hash::make('pass-1234'),
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-',
            'role_id' => $role->id, 'mailing_name' => $userName, 'category_name' => 'BOTH', 'system_id' => 'SYS_' . $userName,
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ]);

        return AuthUser::findOrFail($user->user_id);
    }

    public function test_a_user_saves_changes_and_resets_their_columns(): void
    {
        Passport::actingAs($this->makeUser('head_a', '9000000001'), [], 'api');

        $this->getJson('/api/v1/column-preferences')->assertOk()->assertJsonPath('data', []);

        $this->putJson('/api/v1/column-preferences/phone-book', ['hidden' => ['role'], 'order' => ['name', 'role', 'phone_no']])
            ->assertOk()
            ->assertJsonPath('data.hidden', ['role']);
        // Saving again replaces the row.
        $this->putJson('/api/v1/column-preferences/phone-book', ['hidden' => [], 'order' => ['phone_no', 'name']])->assertOk();
        $this->assertSame(1, ColumnPreference::count());

        $this->getJson('/api/v1/column-preferences')
            ->assertOk()
            ->assertJsonPath('data.phone-book.hidden', [])
            ->assertJsonPath('data.phone-book.order', ['phone_no', 'name']);

        $this->deleteJson('/api/v1/column-preferences/phone-book')->assertOk();
        $this->assertSame(0, ColumnPreference::count());
    }

    public function test_each_account_only_sees_and_changes_its_own(): void
    {
        $first = $this->makeUser('head_a', '9000000001');
        $second = $this->makeUser('head_b', '9000000002');

        Passport::actingAs($first, [], 'api');
        $this->putJson('/api/v1/column-preferences/orders', ['hidden' => ['grams'], 'order' => []])->assertOk();

        Passport::actingAs($second, [], 'api');
        $this->getJson('/api/v1/column-preferences')->assertOk()->assertJsonPath('data', []);
        // An id in the body is ignored: the owner is the token's account.
        $this->putJson('/api/v1/column-preferences/orders', ['hidden' => ['status'], 'order' => [], 'user_id' => $first->user_id])->assertOk();
        $this->deleteJson('/api/v1/column-preferences/orders')->assertOk();

        $this->assertSame(['grams'], ColumnPreference::where('user_id', $first->user_id)->firstOrFail()->hidden_columns);
        $this->assertSame(1, ColumnPreference::count());
    }

    public function test_the_admin_console_has_its_own_setup_and_it_is_not_audited(): void
    {
        $admin = $this->makeAdmin();
        $this->signInToAdminConsoleAs($admin);
        $before = SystemLog::count();

        $this->putJson('/api/v1/admin/column-preferences/users', ['hidden' => ['phone_number'], 'order' => []])->assertOk();
        $this->getJson('/api/v1/admin/column-preferences')
            ->assertOk()
            ->assertJsonPath('data.users.hidden', ['phone_number']);

        $row = ColumnPreference::firstOrFail();
        $this->assertSame($admin->id, (int) $row->admin_id);
        $this->assertNull($row->user_id);
        $this->assertSame($before, SystemLog::count());
    }

    public function test_bad_input_is_a_422(): void
    {
        Passport::actingAs($this->makeUser('head_a', '9000000001'), [], 'api');

        $this->putJson('/api/v1/column-preferences/orders', [])->assertStatus(422)->assertJsonValidationErrors(['hidden', 'order']);
        $this->putJson('/api/v1/column-preferences/orders', ['hidden' => 'grams', 'order' => []])->assertStatus(422);
        $this->putJson('/api/v1/column-preferences/orders', ['hidden' => ['a b'], 'order' => []])->assertStatus(422);
        $this->putJson('/api/v1/column-preferences/Bad_Key', ['hidden' => [], 'order' => []])
            ->assertStatus(422)->assertJsonValidationErrors(['table_key']);
        $this->assertSame(0, ColumnPreference::count());
    }

    public function test_signed_out_requests_are_refused(): void
    {
        $this->getJson('/api/v1/column-preferences')->assertStatus(401);
        $this->getJson('/api/v1/admin/column-preferences')->assertStatus(401);
    }

    public function test_the_server_csvs_follow_the_chosen_columns(): void
    {
        $record = ['stock_id' => 7, 'grams' => 1.5, 'remarks' => 'ok'];
        $csv = function ($response): string {
            ob_start();
            $response->sendContent();

            return trim(ob_get_clean());
        };

        $this->assertSame("remarks,stock_id\nok,7", $csv(ReportCsv::itemsObcb(['records' => [$record]], columns: 'remarks,stock_id,unknown')));
        // No setup, or nothing recognised: the file is as before.
        $this->assertSame("stock_id,grams,remarks\n7,1.5,ok", $csv(ReportCsv::itemsObcb(['records' => [$record]], columns: '')));
        $this->assertSame("stock_id,grams,remarks\n7,1.5,ok", $csv(ReportCsv::itemsObcb(['records' => [$record]], columns: 'unknown')));
        $this->assertSame(
            "TYPE\nOUT_RECORDS\ngrams\n1.5",
            $csv(ReportCsv::consolidated(['out_details' => ['records' => [$record]]], columns: 'grams')),
        );
    }
}
