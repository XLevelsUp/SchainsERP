<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;

/**
 * Which items open the lot picker (MetalPickerModal) on Stock Out/In, GMS
 * Out/In, Item Change and Item Conversion: the `metal_popup_items` system
 * setting, a list of item ids (seeded with Metal, 2026-11-12).
 * StockDetailsController::getAvailableMetals refuses any other item.
 *
 * Set per item from the console's Items page, "Opens Lot Picker" (agreed
 * 2026-12-23); every item in the API carries `opens_lot_picker`. System
 * Settings refuses the key, so it is changed in one place only.
 */
class LotPickerItems
{
    public const KEY = 'metal_popup_items';

    /** @return list<int> */
    public static function ids(): array
    {
        $value = SystemSetting::get(self::KEY, []);

        return is_array($value) ? array_values(array_map('intval', $value)) : [];
    }

    /** Switches one item on or off, keeping the others. */
    public static function set(int $itemId, bool $opens): void
    {
        DB::transaction(function () use ($itemId, $opens) {
            $setting = SystemSetting::where('setting_key', self::KEY)->lockForUpdate()->first()
                ?? SystemSetting::create([
                    'setting_key' => self::KEY,
                    'setting_value' => [],
                    'description' => 'Items that open the metal lot picker on stock entry screens',
                ]);

            $ids = array_map('intval', is_array($setting->setting_value) ? $setting->setting_value : []);
            $ids = $opens ? [...$ids, $itemId] : array_filter($ids, fn (int $id) => $id !== $itemId);
            $ids = array_values(array_unique($ids));
            sort($ids);

            $setting->update(['setting_value' => $ids]);
        });
    }
}
