<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsersItemsMapping extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'users_items_mappings';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'item_id',
        'user_id',
        'added_at',
        'item_grams_total',
        'item_purity_total',
        'stone_cost_grand_total',
        'beads_cost_grand_total',
        'beads_stone_cost_grand_total',
        'last_txn_date',
        'is_primary',
    ];

    protected $casts = [
        'item_id' => 'integer',
        'user_id' => 'integer',
        'added_at' => 'datetime',
        'item_grams_total' => 'decimal:4',
        'item_purity_total' => 'decimal:4',
        'stone_cost_grand_total' => 'float',
        'beads_cost_grand_total' => 'float',
        'beads_stone_cost_grand_total' => 'float',
        'last_txn_date' => 'datetime',
        'is_primary' => 'integer',
    ];

    /** Item running totals: hidden from non-heads unless the mapping is theirs. */
    public const BALANCE_FIELDS = [
        'item_grams_total',
        'item_purity_total',
        'stone_cost_grand_total',
        'beads_cost_grand_total',
        'beads_stone_cost_grand_total',
    ];

    public function toArray()
    {
        $data = parent::toArray();

        if (!\App\Support\BalanceVisibility::canSeeBalancesOf($this->user_id)) {
            foreach (self::BALANCE_FIELDS as $field) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id', 'item_id');
    }
}