<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\Company;
use App\Models\Item;
use App\Models\Master;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\UserDetail;
use App\Support\AdminAccess;
use App\Support\CompanyContext;
use App\Support\MasterAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * The master console (agreed 2026-12-30): the team that runs the system adds
 * companies and their admins, and sees nothing inside a company.
 */
class MasterConsoleTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private const PASSWORD = 'master-pass-1';

    private Master $master;

    protected function setUp(): void
    {
        parent::setUp();
        if (!file_exists(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys', ['--no-interaction' => true]);
        }
        foreach (['users', 'admins', 'masters'] as $provider) {
            app(ClientRepository::class)->createPersonalAccessGrantClient("Test {$provider}", $provider);
        }
        $this->master = Master::create(['name' => 'Support', 'user_name' => 'support', 'password_hash' => Hash::make(self::PASSWORD), 'is_active' => true]);
    }

    private function asMaster(): void
    {
        Passport::actingAs($this->master, [MasterAccess::SCOPE], 'master');
    }

    private function form(array $changes = []): array
    {
        return array_merge([
            'name' => 'SAKTHI CHAINS', 'code' => 'sakthi', 'phone_no' => '9876543210', 'address' => 'Coimbatore', 'copy_from' => self::COMPANY,
            'admin_name' => 'Sakthi Admin', 'admin_user_name' => 'sakthi_admin',
            'admin_password' => 'sakthi-login', 'admin_password_confirmation' => 'sakthi-login',
            'admin_special_password' => 'sakthi-special', 'admin_special_password_confirmation' => 'sakthi-special',
        ], $changes);
    }

    private function user(string $name, int $roleId, string $phone): UserDetail
    {
        return UserDetail::create([
            'name' => $name, 'user_name' => $name, 'password_hash' => Hash::make('user-pass'), 'address' => '-', 'signature' => '-', 'code' => '-',
            'phone_no' => $phone, 'proff' => '-', 'role_id' => $roleId, 'mailing_name' => $name, 'category_name' => 'BOTH', 'system_id' => $name,
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false, 'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ]);
    }

    /** Drops the acting account so the next request signs in with its own token. */
    private function withToken2(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_signing_in_and_the_three_realms_stay_apart(): void
    {
        $this->makeAdmin('admin_a');
        $head = $this->user('head_a', Role::create(['role' => 'HEAD'])->id, '9000000001');

        $this->postJson('/api/v1/master/login', ['user_name' => 'support', 'password' => 'wrong'])->assertUnauthorized();
        $this->postJson('/api/v1/master/login', ['user_name' => 'admin_a', 'password' => $this->adminPassword])->assertUnauthorized();
        $master = $this->postJson('/api/v1/master/login', ['user_name' => 'support', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonMissingPath('data.master.password_hash')->json('data.token');
        $admin = $this->postJson('/api/v1/admin/login', ['user_name' => 'admin_a', 'password' => $this->adminPassword])->assertOk()->json('data.token');
        $app = $this->postJson('/api/v1/login', ['user_name' => $head->user_name, 'password' => 'user-pass'])->assertOk()->json('data.token');

        $pages = ['master' => '/api/v1/master/companies', 'admin' => '/api/v1/admin/me', 'app' => '/api/v1/me'];
        foreach (compact('master', 'admin', 'app') as $realm => $token) {
            foreach ($pages as $page => $url) {
                $status = $this->withToken2($token)->getJson($url)->status();
                $realm === $page
                    ? $this->assertSame(200, $status, "{$realm} token on {$url}")
                    : $this->assertContains($status, [401, 403], "{$realm} token on {$url}");
            }
        }
        $this->getJson('/api/v1/master/companies')->assertStatus(401);
    }

    public function test_a_new_company_gets_its_own_copy_of_the_setup_lists_and_an_admin(): void
    {
        $role = Role::create(['role' => 'HEAD', 'cash_actions' => ['PAY']]);
        $gold = Item::create(['item_name' => 'GOLD', 'is_active' => true, 'default_touch' => 92, 'item_touch' => 92, 'is_need_fitem_shown' => false, 'is_barcode' => false, 'is_no_barcode' => false]);
        $metal = Item::create(['item_name' => 'Metal', 'is_active' => true, 'default_touch' => 100, 'item_touch' => 100, 'is_need_fitem_shown' => false, 'is_barcode' => false, 'is_no_barcode' => false]);
        SystemSetting::create(['setting_key' => 'metal_popup_items', 'setting_value' => [$metal->item_id]]);
        SystemSetting::create(['setting_key' => 'per_gram_price', 'setting_value' => ['9000']]);
        $this->user('head_a', $role->id, '9000000001');
        $count = fn (string $table) => DB::table($table)->where('company_id', self::COMPANY)->count();
        $before = array_map($count, $tables = ['roles', 'items', 'cash_categories', 'wastage_details', 'item_descriptions', 'salary_components', 'user_details']);

        $this->asMaster();
        $id = $this->postJson('/api/v1/master/companies', $this->form())->assertCreated()
            ->assertJsonPath('data.code', 'SAKTHI')->assertJsonPath('data.admin.user_name', 'sakthi_admin')->json('data.id');

        $new = fn (string $table) => DB::table($table)->where('company_id', $id)->count();
        $this->assertSame([...array_slice($before, 0, 6), 0], array_map($new, $tables), 'every list, no users');
        $this->assertSame($before, array_map($count, $tables), 'the first company is untouched');
        CompanyContext::run($id, function () use ($gold, $metal) {
            $this->assertSame(['GOLD', 'Metal'], Item::orderBy('order_no')->pluck('item_name')->all());
            $copied = Item::where('item_name', 'Metal')->value('item_id');
            $this->assertNotSame($metal->item_id, $copied);
            $this->assertSame([$copied], SystemSetting::get('metal_popup_items'));
            $this->assertNull(SystemSetting::get('per_gram_price'), 'the gold rate is not copied');
            $this->assertSame(['PAY'], Role::where('role', 'HEAD')->first()->cash_actions);
        });

        $token = $this->postJson('/api/v1/admin/login', ['user_name' => 'sakthi_admin', 'password' => 'sakthi-login'])
            ->assertOk()->assertJsonPath('data.admin.company.name', 'SAKTHI CHAINS')->json('data.token');
        $this->withToken2($token)->getJson('/api/v1/admin/user-details')->assertOk()->assertJsonMissing(['user_name' => 'head_a']);
        $this->artisan('company:check')->assertSuccessful();
    }

    public function test_bad_company_details_are_refused_and_nothing_is_saved(): void
    {
        $this->makeAdmin('admin_a');
        Company::whereKey(self::COMPANY)->update(['name' => 'NIHAA JEWELS', 'code' => 'NIHAA']);
        $this->asMaster();
        $this->postJson('/api/v1/master/companies', $this->form(['name' => 'NIHAA JEWELS', 'code' => 'nihaa', 'phone_no' => '12', 'admin_user_name' => 'admin_a']))
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'code', 'phone_no', 'admin_user_name']);
        $this->postJson('/api/v1/master/companies', $this->form(['admin_special_password' => 'sakthi-login', 'admin_special_password_confirmation' => 'sakthi-login']))
            ->assertStatus(422)->assertJsonValidationErrors('admin_special_password');
        $this->assertSame(1, Company::count());
        $this->assertSame(1, Admin::count());
    }

    public function test_switching_a_company_off_locks_out_its_people_only(): void
    {
        $this->makeAdmin('admin_a');
        $head = $this->user('head_a', Role::create(['role' => 'HEAD'])->id, '9000000001');
        $this->asMaster();
        $sakthi = $this->postJson('/api/v1/master/companies', $this->form())->assertCreated()->json('data.id');
        $token = $this->postJson('/api/v1/login', ['user_name' => 'head_a', 'password' => 'user-pass'])->assertOk()->json('data.token');

        $this->asMaster();
        $url = '/api/v1/master/companies/' . self::COMPANY . '/status';
        $this->putJson($url, ['is_active' => false])->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->putJson($url, ['is_active' => false, 'current_password' => 'nope'])->assertStatus(422);
        $this->putJson($url, ['is_active' => false, 'current_password' => self::PASSWORD])->assertOk()->assertJsonPath('data.is_active', false);

        $this->withToken2($token)->getJson('/api/v1/me')->assertStatus(401);
        $this->postJson('/api/v1/login', ['user_name' => 'head_a', 'password' => 'user-pass'])->assertForbidden();
        $this->postJson('/api/v1/admin/login', ['user_name' => 'admin_a', 'password' => $this->adminPassword])->assertForbidden();
        $this->postJson('/api/v1/admin/login', ['user_name' => 'sakthi_admin', 'password' => 'sakthi-login'])->assertOk();

        $this->asMaster();
        $this->putJson($url, ['is_active' => true, 'current_password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/login', ['user_name' => 'head_a', 'password' => 'user-pass'])->assertOk();
        $this->assertTrue((bool) $head->fresh()->is_active);
        $this->assertGreaterThan(1, $sakthi);
    }

    public function test_changing_a_companys_admin(): void
    {
        $admin = $this->makeAdmin('admin_a');
        $token = $this->postJson('/api/v1/admin/login', ['user_name' => 'admin_a', 'password' => $this->adminPassword])->assertOk()->json('data.token');
        $this->asMaster();
        $url = '/api/v1/master/companies/' . self::COMPANY . '/admin';
        $base = ['admin_name' => 'New name', 'admin_user_name' => 'admin_a', 'current_password' => self::PASSWORD];

        $this->putJson($url, ['current_password' => 'nope'] + $base)->assertStatus(422);
        // Empty passwords keep the current ones, and the session.
        $this->putJson($url, $base)->assertOk()->assertJsonPath('data.admin.name', 'New name');
        $this->assertTrue(Hash::check($this->adminPassword, $admin->fresh()->password_hash));
        $this->withToken2($token)->getJson('/api/v1/admin/me')->assertOk();

        $this->asMaster();
        $this->putJson($url, $base + ['admin_password' => $this->adminSpecialPassword, 'admin_password_confirmation' => $this->adminSpecialPassword])
            ->assertStatus(422)->assertJsonValidationErrors('admin_password');
        $this->putJson($url, $base + ['admin_password' => 'brand-new-1', 'admin_password_confirmation' => 'brand-new-1'])->assertOk();
        $this->withToken2($token)->getJson('/api/v1/admin/me')->assertStatus(401);
        $this->assertSame(1, Admin::count());
    }

    public function test_the_logo_is_kept_replaced_and_removed(): void
    {
        Storage::fake('public');
        $this->asMaster();
        $company = Company::findOrFail(self::COMPANY);
        $fields = ['_method' => 'PUT', 'name' => $company->name, 'code' => $company->code];
        $url = '/api/v1/master/companies/' . self::COMPANY;

        $this->post($url, $fields + ['logo' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertOk();
        $first = $company->fresh()->logo;
        Storage::disk('public')->assertExists($first);
        $this->post($url, $fields, ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($first, $company->fresh()->logo);
        $this->post($url, $fields + ['remove_logo' => '1'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.logo_url', null);
        Storage::disk('public')->assertMissing($first);
    }

    public function test_everything_is_logged_without_the_passwords(): void
    {
        $this->asMaster();
        $id = $this->postJson('/api/v1/master/companies', $this->form())->assertCreated()->json('data.id');
        $log = DB::table('system_logs')->where('action', 'COMPANY_CREATE')->first();

        $this->assertSame($this->master->id, (int) $log->master_id);
        $this->assertNull($log->company_id);
        $this->assertSame($id, (int) $log->reference_id);
        $this->assertStringNotContainsString('sakthi-login', $log->payload);
        $this->assertStringNotContainsString('sakthi-special', $log->payload);
    }

    public function test_the_master_commands(): void
    {
        $this->artisan('master:create', ['user_name' => 'second'])
            ->expectsQuestion('Password', 'long-enough-1')->expectsQuestion('Password (again)', 'long-enough-1')->assertSuccessful();
        $this->artisan('master:create', ['user_name' => 'second'])->assertFailed();
        $this->artisan('master:create', ['user_name' => 'second', '--reset' => true])
            ->expectsQuestion('Password', 'another-one-2')->expectsQuestion('Password (again)', 'another-one-2')->assertSuccessful();
        $this->assertTrue(Hash::check('another-one-2', Master::where('user_name', 'second')->value('password_hash')));

        Company::create(['name' => 'SAKTHI CHAINS', 'code' => 'SAKTHI', 'is_active' => true]);
        $this->artisan('admin:create', ['user_name' => 'x'])->expectsOutputToContain('--company=CODE')->assertFailed();
    }
}
