<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\Item;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\UserDetail;
use App\Support\LotPickerItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * "Opens Lot Picker" on the console's Items page (2026-12-23): which items
 * open the lot picker on the stock screens, kept in the metal_popup_items
 * setting and changed only from the Items page.
 */
class LotPickerItemsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesAdmins;

    private Item $metal;
    private Item $fitem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->metal = Item::create(['item_name' => 'Metal', 'order_no' => 1]);
        $this->fitem = Item::create(['item_name' => 'FITEM', 'order_no' => 2, 'is_need_fitem_shown' => true]);
        SystemSetting::create(['setting_key' => LotPickerItems::KEY, 'setting_value' => [$this->metal->item_id]]);

        $this->signInToAdminConsoleAs($this->makeAdmin());
    }

    private function flags(string $url): array
    {
        return array_column($this->getJson($url)->assertOk()->json('data'), 'opens_lot_picker', 'item_name');
    }

    public function test_every_item_says_whether_it_opens_the_lot_picker_in_both_logins(): void
    {
        $this->assertSame(['Metal' => true, 'FITEM' => false], $this->flags('/api/v1/admin/items'));
        $this->getJson("/api/v1/admin/items/{$this->metal->item_id}")->assertJsonPath('data.opens_lot_picker', true);

        $role = Role::create(['role' => 'HEAD']);
        $head = UserDetail::create([
            'name' => 'ZZ LP', 'user_name' => 'zz_lp', 'password_hash' => Hash::make('pass-1234'),
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => '9740000001', 'proff' => '-',
            'role_id' => $role->id, 'mailing_name' => 'zz_lp', 'category_name' => 'BOTH', 'system_id' => 'SYS_zz_lp',
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ]);
        Passport::actingAs(AuthUser::findOrFail($head->user_id));
        $this->assertSame(['Metal' => true, 'FITEM' => false], $this->flags('/api/v1/items'));
    }

    public function test_the_switch_adds_and_removes_the_item_and_keeps_the_others(): void
    {
        $this->putJson("/api/v1/admin/items/{$this->fitem->item_id}", ['opens_lot_picker' => true])
            ->assertOk()->assertJsonPath('data.opens_lot_picker', true);
        $this->assertSame([$this->metal->item_id, $this->fitem->item_id], SystemSetting::get(LotPickerItems::KEY));

        // Sent again: no duplicate.
        $this->putJson("/api/v1/admin/items/{$this->fitem->item_id}", ['opens_lot_picker' => true])->assertOk();
        $this->assertSame([$this->metal->item_id, $this->fitem->item_id], SystemSetting::get(LotPickerItems::KEY));

        $this->putJson("/api/v1/admin/items/{$this->metal->item_id}", ['opens_lot_picker' => false])
            ->assertOk()->assertJsonPath('data.opens_lot_picker', false);
        $this->assertSame([$this->fitem->item_id], SystemSetting::get(LotPickerItems::KEY));

        // Other edits leave the setting alone, and it's never an item column.
        $this->putJson("/api/v1/admin/items/{$this->fitem->item_id}", ['item_touch' => 91.7])->assertOk();
        $this->assertSame([$this->fitem->item_id], SystemSetting::get(LotPickerItems::KEY));
        $this->putJson("/api/v1/admin/items/{$this->fitem->item_id}", ['opens_lot_picker' => 'maybe'])
            ->assertStatus(422)->assertJsonValidationErrors('opens_lot_picker');
    }

    public function test_a_new_item_can_open_it_and_a_deleted_one_leaves_the_list(): void
    {
        $id = $this->postJson('/api/v1/admin/items', ['item_name' => 'ZZ NEW', 'opens_lot_picker' => true])
            ->assertCreated()->assertJsonPath('data.opens_lot_picker', true)->json('data.item_id');
        $this->assertContains($id, SystemSetting::get(LotPickerItems::KEY));

        $this->deleteJson("/api/v1/admin/items/{$id}", [], $this->withSpecialPassword())->assertOk();
        $this->assertSame([$this->metal->item_id], SystemSetting::get(LotPickerItems::KEY));
    }

    public function test_the_setting_works_when_it_was_never_created(): void
    {
        SystemSetting::where('setting_key', LotPickerItems::KEY)->delete();

        $this->assertSame(['Metal' => false, 'FITEM' => false], $this->flags('/api/v1/admin/items'));
        $this->putJson("/api/v1/admin/items/{$this->fitem->item_id}", ['opens_lot_picker' => true])->assertOk();
        $this->assertSame([$this->fitem->item_id], SystemSetting::get(LotPickerItems::KEY));
    }

    public function test_system_settings_refuses_the_key(): void
    {
        $role = Role::create(['role' => 'HEAD']);
        $head = UserDetail::create([
            'name' => 'ZZ LP2', 'user_name' => 'zz_lp2', 'password_hash' => Hash::make('pass-1234'),
            'address' => 'Test', 'signature' => '-', 'code' => '-', 'phone_no' => '9740000002', 'proff' => '-',
            'role_id' => $role->id, 'mailing_name' => 'zz_lp2', 'category_name' => 'BOTH', 'system_id' => 'SYS_zz_lp2',
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ]);
        Passport::actingAs(AuthUser::findOrFail($head->user_id));

        $this->putJson('/api/v1/settings/' . LotPickerItems::KEY, ['setting_value' => [1, 2]])
            ->assertStatus(422)
            ->assertJsonPath('message', "This setting is changed from the admin console's Items page (Opens Lot Picker).");
        $this->assertSame([$this->metal->item_id], SystemSetting::get(LotPickerItems::KEY));
    }
}
