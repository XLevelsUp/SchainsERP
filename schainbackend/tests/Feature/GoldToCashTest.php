<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\CashToGold;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockDetails;
use App\Models\UserDetail;
use App\Models\UsersItemsMapping;
use App\Services\GoldToCashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Gold To Cash as the legacy software books it (2026-12-28): on GOLD (found by
 * name, never by id), the customer's gold up, the head's cash down and the
 * head's gold untouched.
 */
class GoldToCashTest extends TestCase
{
    use RefreshDatabase;

    private UserDetail $head;
    private UserDetail $customer;
    private Item $chain;
    private Item $gold;

    protected function setUp(): void
    {
        parent::setUp();

        $this->head = $this->makeUser('g2c_head', Role::create(['role' => 'HEAD'])->id, '9400000011', 100000, 200, 183);
        $this->customer = $this->makeUser('g2c_customer', Role::create(['role' => 'CUSTOMER'])->id, '9400000012', 500, -60, -55);

        // Item id 3 is Chain here, as on the shared database; GOLD comes later.
        $this->item('Metal');
        $this->item('GMS Metal');
        $this->chain = $this->item('Chain');
        $this->gold = $this->item('Gold ');
        $this->assertSame(3, (int) $this->chain->item_id);

        foreach ([$this->chain->item_id => 20, $this->gold->item_id => 180] as $itemId => $grams) {
            UsersItemsMapping::create(['user_id' => $this->head->user_id, 'item_id' => $itemId,
                'item_grams_total' => $grams, 'item_purity_total' => $grams * 0.915, 'is_primary' => 0]);
        }
    }

    private function makeUser(string $name, int $roleId, string $phone, float $cash, float $grams, float $purity): UserDetail
    {
        return UserDetail::create([
            'name' => $name, 'user_name' => $name, 'password_hash' => 'dummy', 'address' => 'Test',
            'signature' => '-', 'code' => '-', 'phone_no' => $phone, 'proff' => '-', 'role_id' => $roleId,
            'mailing_name' => $name, 'category_name' => 'BOTH', 'system_id' => 'SYS_' . strtoupper($name),
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
            'rak_cash_balance' => $cash, 'rak_rtgs_balance' => 0,
            'grams_grand_total' => $grams, 'purity_grand_total' => $purity,
        ]);
    }

    private function item(string $name): Item
    {
        return Item::create(['item_name' => $name, 'is_active' => true, 'default_touch' => 92, 'item_touch' => 90,
            'is_need_fitem_shown' => false, 'is_barcode' => false, 'is_no_barcode' => true]);
    }

    private function payload(): array
    {
        return [
            'head_id' => $this->head->user_id, 'customer_id' => $this->customer->user_id,
            'total_grams' => 10, 'touch' => 91.6, 'total_gold' => 9.16, 'per_gram_cash' => 7000, 'total_cash' => 64120,
            'amount_sources' => [['source' => 'CASH_ON_HAND', 'amount' => 64120]],
        ];
    }

    /** [cash, grams total, purity total, Chain grams, Chain purity, GOLD grams, GOLD purity] */
    private function balances(UserDetail $user): array
    {
        $fresh = $user->fresh();
        $out = [$fresh->rak_cash_balance, $fresh->grams_grand_total, $fresh->purity_grand_total];
        foreach ([$this->chain, $this->gold] as $item) {
            $row = UsersItemsMapping::where('user_id', $user->user_id)->where('item_id', $item->item_id)->first();
            array_push($out, $row->item_grams_total ?? 0, $row->item_purity_total ?? 0);
        }

        return array_map(fn ($v) => round((float) $v, 4), $out);
    }

    public function test_books_gold_and_leaves_the_heads_gold_alone(): void
    {
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        $id = $this->postJson('/api/v1/gold-to-cash', $this->payload())->assertCreated()->json('data.cash_to_gold_id');

        $this->assertEquals([35880, 200, 183, 20, 18.3, 180, 164.7], $this->balances($this->head));
        $this->assertEquals([500, -50, -45.84, 0, 0, 10, 9.16], $this->balances($this->customer));

        $record = CashToGold::findOrFail($id);
        $stock = StockDetails::findOrFail($record->stock_id);
        $this->assertSame((int) $this->gold->item_id, (int) $record->item_id);
        $this->assertSame((int) $this->gold->item_id, (int) $stock->item_id);
        $this->assertSame([$this->head->user_id, $this->customer->user_id, 'IN'], [(int) $stock->given_by, (int) $stock->given_to, $stock->stock_type]);
        $this->assertEquals([-60, -50], [(float) $stock->bill->ob_grams, (float) $stock->bill->cb_grams]);
        $this->assertEquals([200, 200], [(float) $stock->bill->from_ob_grams, (float) $stock->bill->from_cb_grams]);
    }

    public function test_without_a_gold_item_nothing_is_saved(): void
    {
        $this->gold->update(['item_name' => 'Yellow']);
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        $this->postJson('/api/v1/gold-to-cash', $this->payload())->assertStatus(422)
            ->assertJsonPath('message', 'Gold To Cash needs an item named GOLD. Add it on the Items page first.');

        $this->assertSame(0, CashToGold::count());
        $this->assertEquals(100000, $this->balances($this->head)[0]);
    }

    /** An entry from before the fix: on Chain, with the gold also taken off the head. */
    private function oldEntry(): CashToGold
    {
        $record = app(GoldToCashService::class)->store($this->payload(), $this->head->user_id,
            ['item_id' => $this->chain->item_id, 'head_gold_moved' => true]);
        $this->assertEquals([35880, 190, 173.84, 10, 9.14, 180, 164.7], $this->balances($this->head));
        $this->assertEquals([500, -50, -45.84, 10, 9.16, 0, 0], $this->balances($this->customer));

        return $record;
    }

    public function test_correcting_an_old_entry_undoes_chain_and_books_gold(): void
    {
        $record = $this->oldEntry();
        Passport::actingAs(AuthUser::findOrFail($this->head->user_id));

        $this->postJson("/api/v1/gold-entries/{$record->getKey()}/correct", ['remarks' => 'on GOLD'])->assertOk();

        $this->assertEquals([35880, 200, 183, 20, 18.3, 180, 164.7], $this->balances($this->head));
        $this->assertEquals([500, -50, -45.84, 0, 0, 10, 9.16], $this->balances($this->customer));
    }

    public function test_delete_puts_every_balance_back(): void
    {
        $before = [$this->balances($this->head), $this->balances($this->customer)];
        $service = app(GoldToCashService::class);

        $new = $service->store($this->payload(), $this->head->user_id);
        $service->delete($new->getKey());
        $this->assertEquals($before, [$this->balances($this->head), $this->balances($this->customer)]);

        $service->delete($this->oldEntry()->getKey());
        $this->assertEquals($before, [$this->balances($this->head), $this->balances($this->customer)]);
    }
}
