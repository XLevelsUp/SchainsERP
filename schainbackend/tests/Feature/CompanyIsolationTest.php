<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\BankDetail;
use App\Models\CashTxnDetail;
use App\Models\Company;
use App\Models\HeadEmployeeMapping;
use App\Models\Item;
use App\Models\PhoneBook;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\StockDetails;
use App\Models\SystemLog;
use App\Models\UserDetail;
use App\Models\UsersItemsMapping;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Two companies on one database (agreed 2026-12-30): nobody ever sees,
 * names or changes the other company's records. Company A's rows all carry
 * the text SECRETA, B's SECRETB, so a leak shows in any response.
 */
class CompanyIsolationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private int $other;
    /** @var array<int, array<string, mixed>> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.special_password_enabled' => true]);
        $this->other = Company::create(['name' => 'SECRETB CHAINS', 'code' => 'B', 'is_active' => true])->id;
        Company::whereKey(self::COMPANY)->update(['name' => 'SECRETA JEWELS']);
        $this->made[self::COMPANY] = $this->fill(self::COMPANY, 'SECRETA', '81');
        $this->made[$this->other] = $this->fill($this->other, 'SECRETB', '82');
    }

    /** One of everything a listing shows, for one company. */
    private function fill(int $company, string $mark, string $phone): array
    {
        $admin = $this->makeAdmin("{$mark}_admin", ['name' => "{$mark} admin"], $company);

        return CompanyContext::run($company, function () use ($mark, $phone, $admin) {
            $roles = [];
            foreach (['HEAD', 'CUSTOMER', 'EMPLOYEE', 'SALARY'] as $name) {
                $roles[$name] = Role::create(['role' => $name]);
            }
            Role::create(['role' => "{$mark} ROLE"]);
            $user = fn (string $role, int $n) => UserDetail::create([
                'name' => "{$mark} {$role}", 'user_name' => "{$mark}_{$role}", 'password_hash' => bcrypt("{$mark}-pass"),
                'address' => $mark, 'signature' => '-', 'code' => '-', 'phone_no' => "{$phone}0000000{$n}", 'proff' => '-',
                'role_id' => $roles[$role]->id, 'mailing_name' => $mark, 'category_name' => 'BOTH', 'system_id' => "{$mark}-{$n}",
                'is_customerfitem_cal_enabled' => true, 'is_customerfitem_cal_in_enabled' => true,
                'is_active' => true, 'is_delete' => false, 'is_billable' => true, 'is_salary_person' => $role === 'SALARY',
                'is_phone_book_need_shown' => true, 'is_item_change_need_shown' => true, 'is_item_conversion_need_shown' => true,
                'is_cash_mngmt_need_to_shown' => true, 'is_create_order_shown' => true, 'is_customer_touch_need_shown' => true,
                'grams_grand_total' => 500, 'purity_grand_total' => 500, 'rak_cash_balance' => 90000,
            ]);
            $head = $user('HEAD', 1);
            $customer = $user('CUSTOMER', 2);
            $employee = $user('EMPLOYEE', 3);
            $salary = $user('SALARY', 4);
            $item = Item::create(['item_name' => "{$mark} GOLD", 'is_active' => true, 'default_touch' => 92, 'item_touch' => 92, 'is_need_fitem_shown' => true, 'is_barcode' => false, 'is_no_barcode' => false]);
            foreach ([$customer, $employee, $salary] as $u) {
                HeadEmployeeMapping::create(['head_id' => $head->user_id, 'employee_id' => $u->user_id]);
            }
            foreach ([$head, $customer] as $u) {
                UsersItemsMapping::create(['user_id' => $u->user_id, 'item_id' => $item->item_id, 'item_grams_total' => 500, 'item_purity_total' => 500, 'is_primary' => 1]);
            }
            $bank = BankDetail::create(['account_name' => "{$mark} BANK", 'ledger_balance' => 7000, 'is_active' => true]);
            $stock = StockDetails::create([
                'item_id' => $item->item_id, 'given_by' => $head->user_id, 'given_to' => $customer->user_id, 'type' => 'NORMAL',
                'entry_type' => 'NORMAL', 'stock_type' => 'OUT', 'grams' => 10, 'touch' => 92, 'purity' => 9.2, 'waste_value' => 1, 'balance' => 10,
                'remarks' => "{$mark} stock", 'added_by' => $head->user_id, 'added_at' => now(),
            ]);
            $cash = CashTxnDetail::create([
                'type' => 'EXPENSE', 'sender_id' => $head->user_id, 'recipient_id' => $customer->user_id, 'amount' => 1234,
                'payment_method' => 'CASH_ON_HAND', 'remarks' => "{$mark} cash", 'added_by' => $head->user_id,
            ]);
            $phoneBook = PhoneBook::create(['name' => "{$mark} CONTACT", 'phone_no' => "{$phone}00000009", 'is_active' => true]);
            $reminder = Reminder::create(['description' => "{$mark} note", 'added_by' => $head->user_id, 'assign_to' => $head->user_id, 'remainder_at' => now()->toDateString()]);
            SalaryComponent::create(['component_name' => "{$mark} BASIC", 'percentage' => 40, 'is_active' => true]);
            SystemLog::create(['module' => 'STOCK', 'action' => 'STOCK_OUT', 'user_id' => $head->user_id, 'description' => "{$mark} log", 'created_at' => now()]);

            return compact('admin', 'head', 'customer', 'employee', 'salary', 'item', 'bank', 'stock', 'cash', 'phoneBook', 'reminder', 'roles');
        });
    }

    private function signInHead(int $company): void
    {
        Passport::actingAs(AuthUser::findOrFail($this->made[$company]['head']->user_id));
    }

    /** Every parameterless GET route of a realm. */
    private function listings(string $guard): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true)
                && in_array("auth:{$guard}", $route->gatherMiddleware(), true)
                && !str_contains($route->uri(), '{')) {
                $uris[] = '/' . $route->uri();
            }
        }

        return $uris;
    }

    /** Filters that make most listings answer; each names the reader's own records. */
    private function filters(int $company): string
    {
        $m = $this->made[$company];

        return http_build_query([
            'from_date' => now()->subDay()->toDateString(), 'to_date' => now()->toDateString(), 'date' => now()->toDateString(),
            'head_id' => $m['head']->user_id, 'per_page' => 100,
        ]);
    }

    private function body(\Illuminate\Testing\TestResponse $response): string
    {
        return $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse
            ? $response->streamedContent()
            : (string) $response->getContent();
    }

    /** Sweeps one realm's listings as one company; returns how many answered with that company's own data. */
    private function sweep(string $guard, int $company, string $own, string $foreign): int
    {
        $showedOwn = 0;
        foreach ($this->listings($guard) as $uri) {
            foreach (['', '?' . $this->filters($company)] as $query) {
                $guard === 'admin' ? $this->signInToAdminConsoleAs($this->made[$company]['admin']) : $this->signInHead($company);
                $response = $this->getJson($uri . $query, $this->withSpecialPassword());
                $this->assertLessThan(500, $response->baseResponse->getStatusCode(), "{$uri}{$query} failed: " . substr((string) $response->getContent(), 0, 300));
                $body = $this->body($response);
                $this->assertStringNotContainsString($foreign, $body, "{$uri}{$query} showed the other company's data");
                $showedOwn += str_contains($body, $own) ? 1 : 0;
            }
        }

        return $showedOwn;
    }

    public function test_no_app_listing_shows_the_other_company(): void
    {
        $this->assertGreaterThan(20, $this->sweep('api', self::COMPANY, 'SECRETA', 'SECRETB'));
        $this->assertGreaterThan(20, $this->sweep('api', $this->other, 'SECRETB', 'SECRETA'));
    }

    public function test_no_console_listing_shows_the_other_company(): void
    {
        $this->assertGreaterThan(12, $this->sweep('admin', self::COMPANY, 'SECRETA', 'SECRETB'));
        $this->assertGreaterThan(12, $this->sweep('admin', $this->other, 'SECRETB', 'SECRETA'));
    }

    public function test_the_other_companys_ids_are_not_found(): void
    {
        $a = $this->made[self::COMPANY];
        $ids = [
            'user-details' => $a['head']->user_id, 'items' => $a['item']->item_id, 'roles' => $a['roles']['HEAD']->id,
            'reminders' => $a['reminder']->id, 'bank-details' => $a['bank']->bank_id, 'cash-txn-details' => $a['cash']->txn_id,
        ];
        foreach ($ids as $resource => $id) {
            $this->signInHead($this->other);
            $response = $this->getJson("/api/v1/{$resource}/{$id}");
            $this->assertStringNotContainsString('SECRETA', (string) $response->getContent(), $resource);
            $this->assertContains($response->status(), [403, 404, 405], "{$resource}/{$id} answered {$response->status()}");
        }

        $this->signInToAdminConsoleAs($this->made[$this->other]['admin']);
        foreach (['user-details' => $a['head']->user_id, 'roles' => $a['roles']['HEAD']->id, 'items' => $a['item']->item_id] as $resource => $id) {
            $this->getJson("/api/v1/admin/{$resource}/{$id}")->assertNotFound();
        }
    }

    public function test_the_other_companys_users_and_items_cannot_be_used_in_an_entry(): void
    {
        $a = $this->made[self::COMPANY];
        $b = $this->made[$this->other];
        $before = $this->balances();

        $this->signInHead($this->other);
        $row = fn (Item $item) => ['item_id' => $item->item_id, 'grams' => 5, 'touch' => 92, 'added_at' => now()->toDateTimeString()];
        $this->postJson('/api/v1/stock/out', ['given_by' => $b['head']->user_id, 'given_to' => $a['customer']->user_id, 'items' => [$row($b['item'])]])
            ->assertStatus(422)->assertJsonValidationErrors('given_to');
        $this->postJson('/api/v1/stock/out', ['given_by' => $b['head']->user_id, 'given_to' => $b['customer']->user_id, 'items' => [$row($a['item'])]])
            ->assertStatus(422)->assertJsonValidationErrors('items.0.item_id');
        $this->postJson('/api/v1/cash-txn-details/out', ['sender_id' => $b['head']->user_id, 'recipient_id' => $a['customer']->user_id, 'amount' => 10, 'payment_method' => 'CASH_ON_HAND'])
            ->assertStatus(422);

        $this->signInToAdminConsoleAs($b['admin']);
        $this->putJson("/api/v1/admin/user-details/{$a['head']->user_id}/status", ['is_active' => false])->assertNotFound();
        $this->putJson("/api/v1/admin/roles/{$a['roles']['HEAD']->id}/status", ['is_active' => false], $this->withSpecialPassword())->assertNotFound();
        $this->deleteJson("/api/v1/admin/items/{$a['item']->item_id}", [], $this->withSpecialPassword())->assertNotFound();

        $this->assertSame($before, $this->balances());
        $this->assertTrue((bool) DB::table('user_details')->where('user_id', $a['head']->user_id)->value('is_active'));
    }

    public function test_an_entry_saves_and_moves_balances_in_its_own_company(): void
    {
        $a = $this->made[self::COMPANY];
        $b = $this->made[$this->other];
        $this->signInHead($this->other);
        $this->postJson('/api/v1/stock/out', [
            'given_by' => $b['head']->user_id, 'given_to' => $b['customer']->user_id,
            'items' => [['item_id' => $b['item']->item_id, 'grams' => 5, 'touch' => 92, 'added_at' => now()->toDateTimeString()]],
        ])->assertSuccessful();

        $row = DB::table('stock_details')->orderByDesc('stock_id')->first();
        $this->assertSame($this->other, (int) $row->company_id);
        $grams = fn (UserDetail $u) => (float) DB::table('user_details')->where('user_id', $u->user_id)->value('grams_grand_total');
        $this->assertSame([495.0, 505.0], [$grams($b['head']), $grams($b['customer'])]);
        $this->assertSame([500.0, 500.0], [$grams($a['head']), $grams($a['customer'])]);
        $this->artisan('company:check')->assertSuccessful();
    }

    public function test_the_check_finds_a_row_that_crosses_companies(): void
    {
        DB::table('stock_details')->where('stock_id', $this->made[self::COMPANY]['stock']->stock_id)
            ->update(['given_to' => $this->made[$this->other]['customer']->user_id]);
        if (Schema::getForeignKeys('stock_details') === []) {
            $this->markTestSkipped('No foreign keys to read here.');
        }
        $this->artisan('company:check')->assertFailed();
    }

    public function test_menus_and_prints_get_the_companys_own_name(): void
    {
        foreach ([self::COMPANY => 'SECRETA JEWELS', $this->other => 'SECRETB CHAINS'] as $company => $name) {
            $this->signInHead($company);
            $this->getJson('/api/v1/settings/company_name')->assertOk()->assertJsonPath('data.setting_value', $name);
            $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.company.name', $name);
            $this->signInToAdminConsoleAs($this->made[$company]['admin']);
            $this->getJson('/api/v1/admin/settings/company_name')->assertOk()->assertJsonPath('data.setting_value', $name);
        }
        $this->signInHead($this->other);
        $this->putJson('/api/v1/settings/company_name', ['setting_value' => ['X']])->assertStatus(422);
    }

    public function test_the_same_person_can_be_in_both_companies(): void
    {
        $a = $this->made[self::COMPANY]['customer'];
        $b = $this->made[$this->other];
        $this->signInHead($this->other);
        // Same name and phone number as company A's customer.
        $this->postJson('/api/v1/user-details/quick-add', [
            'role_id' => $b['roles']['CUSTOMER']->id, 'name' => $a->user_name, 'phone_no' => $a->phone_no, 'head_ids' => [$b['head']->user_id],
        ])->assertCreated();

        $this->assertSame(2, DB::table('user_details')->where('phone_no', $a->phone_no)->distinct()->count('company_id'));
        // Within a company it's still refused.
        $this->postJson('/api/v1/user-details/quick-add', [
            'role_id' => $b['roles']['CUSTOMER']->id, 'name' => 'Someone else', 'phone_no' => $a->phone_no, 'head_ids' => [$b['head']->user_id],
        ])->assertStatus(422)->assertJsonValidationErrors('phone_no');
    }

    public function test_a_sign_in_name_is_taken_across_companies(): void
    {
        $taken = $this->made[self::COMPANY]['head']->user_name;
        $rule = fn (string $role) => CompanyContext::run($this->other, function () use ($taken, $role) {
            $errors = [];
            (new \App\Rules\FreeSignInName($this->made[$this->other]['roles'][$role]->id))
                ->validate('user_name', $taken, function (string $message) use (&$errors) { $errors[] = $message; });
            return $errors;
        });

        $this->assertCount(1, $rule('HEAD'));
        $this->assertStringNotContainsStringIgnoringCase('compan', $rule('HEAD')[0]);
        $this->assertSame([], $rule('CUSTOMER'), 'a customer never signs in');
    }

    public function test_an_account_without_a_company_gets_nothing(): void
    {
        $user = AuthUser::findOrFail($this->made[self::COMPANY]['head']->user_id);
        $user->setRawAttributes(['company_id' => null] + $user->getAttributes());
        Passport::actingAs($user);
        $this->getJson('/api/v1/items')->assertForbidden();
    }

    public function test_company_data_is_refused_when_no_company_is_set(): void
    {
        CompanyContext::set(null);
        $this->expectException(\App\Exceptions\MissingCompanyException::class);
        UserDetail::count();
    }

    public function test_a_row_never_moves_to_another_company(): void
    {
        $item = $this->made[self::COMPANY]['item'];
        $item->company_id = $this->other;
        $this->expectException(\LogicException::class);
        $item->save();
    }

    /** Guards the rule itself: new code can't reach a company's table around the filter. */
    public function test_every_company_table_is_only_reached_through_the_filter(): void
    {
        $allowed = ['CompanyDb.php', 'CompanySetupService.php', 'CheckCompanies.php'];
        $problems = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || in_array($file->getFilename(), $allowed, true)) {
                continue;
            }
            $code = php_strip_whitespace($file->getPathname());
            if (preg_match('/(?<![A-Za-z])DB::(table|select|statement|insert|update|delete|unprepared)\(|withoutGlobalScopes?\(|createQuietly\(/', $code, $m)) {
                $problems[] = "{$file->getFilename()}: {$m[0]}";
            }
        }
        $this->assertSame([], $problems, 'Use CompanyDb::table() or a model.');

        $without = [];
        foreach (glob(app_path('Models/*.php')) as $path) {
            $class = 'App\\Models\\' . basename($path, '.php');
            $model = new $class();
            if (CompanyContext::covers($model->getTable()) && !$model->hasGlobalScope('company') && !$model instanceof AuthUser) {
                $without[] = $class;
            }
        }
        $this->assertSame([], $without, 'These models need the BelongsToCompany trait.');

        $missing = array_filter(Schema::getTableListing(schemaQualified: false), fn (string $table) => Schema::hasColumn($table, 'company_id')
            && !CompanyContext::covers($table) && !in_array($table, ['admins', 'system_logs'], true));
        $this->assertSame([], array_values($missing));
    }

    private function balances(): array
    {
        return DB::table('user_details')->orderBy('user_id')->get(['user_id', 'grams_grand_total', 'purity_grand_total', 'rak_cash_balance'])
            ->map(fn ($r) => (array) $r)->all();
    }
}
