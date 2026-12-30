<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'items';

    protected $primaryKey = 'item_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'item_name',
        'is_active',
        'default_touch',
        'item_touch',
        'added_at',
        'is_need_fitem_shown',
        'mtouch',
        'is_barcode',
        'is_no_barcode',
        // The order in every item dropdown and list (2026-11-24).
        'order_no',
        // Closing Stock's Item Settings (2026-12-02): null = never set (0%).
        'closing_stock_touch',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'default_touch' => 'float',
        'item_touch' => 'float',
        'added_at' => 'datetime',
        'is_need_fitem_shown' => 'boolean',
        'mtouch' => 'float',
        'is_barcode' => 'boolean',
        'is_no_barcode' => 'boolean',
        'order_no' => 'integer',
        'closing_stock_touch' => 'decimal:3',
    ];

    /**
     * An item created without an order number (seeders, tests, older code)
     * gets the next free one, so the required, unique column is always set.
     */
    protected static function booted(): void
    {
        static::creating(function (Item $item) {
            if ($item->order_no === null) {
                $item->order_no = ((int) static::max('order_no')) + 1;
            }
        });
    }
}