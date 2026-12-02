<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\CompleteHistory;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * The Completed History Report (2026-12-02), a company group page: every
 * user's complete_history, newest first, filtered by User / From Date / To
 * Date, with the totals of Closing Grams, Closing Purity and Amount. Heads
 * only in the app; an admin's special password on every load.
 */
class CompleteHistoryReportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private UserDetail $head;
    private UserDetail $casting;
    private UserDetail $polish;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeAdmin('ch_console');
        $headRole = Role::create(['role' => 'HEAD']);
        $employeeRole = Role::create(['role' => 'EMPLOYEE']);
        $this->head = $this->makeUser('ch_ramesh', $headRole->id);
        $this->casting = $this->makeUser('ch_casting', $employeeRole->id);
        $this->polish = $this->makeUser('ch_polish', $employeeRole->id);

        // The legacy screen's CASTING rows (a few of them).
        $this->complete($this->casting, 10, 25, 0.44, 0.404, '2026-06-03 12:24:00');
        $this->complete($this->casting, 37, 152, 0.56, 0.514, '2026-06-16 20:24:00');
        $this->complete($this->casting, 4202, 4740, 2.14, 1.831, '2026-11-06 15:01:00', ['rate' => 7250.5, 'hallmark' => 45, 'amount' => 1250.25]);
        $this->complete($this->polish, 500, 610, 1.005, 0.9, '2026-11-20 10:00:00');
    }

    private function makeUser(string $userName, int $roleId): UserDetail
    {
        static $phone = 9750000000;

        return UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => 'dummy',
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => (string) ++$phone, 'proff' => '-',
            'role_id' => $roleId, 'mailing_name' => $userName, 'category_name' => 'BOTH',
            'system_id' => 'SYS_' . strtoupper($userName),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => 0, 'rak_rtgs_balance' => 0, 'grams_grand_total' => 0, 'purity_grand_total' => 0,
        ]);
    }

    private function complete(UserDetail $user, int $from, int $to, float $grams, float $purity, string $at, array $extra = []): void
    {
        CompleteHistory::create(array_merge([
            'user_id' => $user->user_id, 'from_stock_id' => $from, 'to_stock_id' => $to,
            'closing_grams' => $grams, 'closing_purity' => $purity, 'added_by' => $this->head->user_id, 'added_at' => $at,
        ], $extra));
    }

    private function signInAs(UserDetail $user): void
    {
        Passport::actingAs(AuthUser::findOrFail($user->user_id));
    }

    private function report(string $query = ''): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/v1/stock/reports/complete-history' . $query, $this->withSpecialPassword());
    }

    public function test_a_head_sees_every_users_completes_newest_first_with_totals(): void
    {
        $this->signInAs($this->head);

        $data = $this->report()->assertOk()->json('data');

        $this->assertSame(4, $data['count']);
        $this->assertSame(['CH_POLISH', 'CH_CASTING', 'CH_CASTING', 'CH_CASTING'], array_column($data['records'], 'user_name'));
        $first = $data['records'][1];
        $this->assertSame(4202, $first['from_stock_id']);
        $this->assertSame(4740, $first['to_stock_id']);
        $this->assertSame('2.140', $first['closing_grams']);
        $this->assertSame('1.831', $first['closing_purity']);
        $this->assertSame('7250.50', $first['rate']);
        $this->assertSame('45.000', $first['hallmark']);
        $this->assertSame('1250.250', $first['amount']);
        $this->assertSame('CH_RAMESH', $first['added_by_name']);
        $this->assertStringStartsWith('2026-11-06 15:01', (string) $first['added_at']);

        $this->assertSame(['grams' => '4.145', 'purity' => '3.649', 'amount' => '1250.250'], $data['totals']);
    }

    public function test_user_and_dates_narrow_the_search_inclusively(): void
    {
        $this->signInAs($this->head);

        $casting = $this->report("?user_id={$this->casting->user_id}")->json('data');
        $this->assertSame(3, $casting['count']);
        $this->assertSame(['grams' => '3.140', 'purity' => '2.749', 'amount' => '1250.250'], $casting['totals']);

        // From empty, To a day: everything up to the end of that day.
        $this->assertSame(2, $this->report('?to_date=2026-06-16')->json('data.count'));
        $this->assertSame(1, $this->report('?from_date=2026-06-16&to_date=2026-06-16')->json('data.count'));
        $this->assertSame(2, $this->report('?from_date=2026-11-01')->json('data.count'));
        $this->assertSame(0, $this->report("?user_id={$this->polish->user_id}&to_date=2026-11-19")->json('data.count'));
    }

    public function test_bad_filters_are_validation_errors(): void
    {
        $this->signInAs($this->head);

        $this->report('?user_id=999999')->assertStatus(422)->assertJsonValidationErrors('user_id');
        $this->report('?from_date=02-12-2026')->assertStatus(422)->assertJsonValidationErrors('from_date');
        $this->report('?from_date=2026-12-02&to_date=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('to_date');
    }

    public function test_every_load_needs_the_special_password_and_heads_only(): void
    {
        $this->signInAs($this->head);
        $this->getJson('/api/v1/stock/reports/complete-history')->assertStatus(422)->assertJsonValidationErrors('special_password');
        $this->getJson('/api/v1/stock/reports/complete-history', $this->withSpecialPassword('wrong-one'))->assertStatus(422);

        $this->signInAs($this->casting);
        $this->report()->assertForbidden();
    }

    public function test_the_console_sees_the_same_with_its_own_special_password(): void
    {
        $this->signInToAdminConsoleAs($this->admin);

        $this->getJson('/api/v1/admin/reports/complete-history')->assertStatus(422);
        $data = $this->getJson("/api/v1/admin/reports/complete-history?user_id={$this->polish->user_id}", $this->withSpecialPassword())
            ->assertOk()->json('data');
        $this->assertSame(1, $data['count']);
        $this->assertSame('1.005', $data['records'][0]['closing_grams']);
    }

    public function test_an_empty_table_is_an_empty_report(): void
    {
        CompleteHistory::query()->delete();
        $this->signInAs($this->head);

        $this->assertSame(
            ['records' => [], 'count' => 0, 'totals' => ['grams' => '0.000', 'purity' => '0.000', 'amount' => '0.000']],
            $this->report()->assertOk()->json('data'),
        );
    }
}
