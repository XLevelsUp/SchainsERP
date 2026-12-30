<?php

namespace App\Services;

use App\Models\Company;
use App\Support\LotPickerItems;
use Illuminate\Support\Facades\DB;

/**
 * What a new company starts with (agreed 2026-12-30): its own copy of
 * another company's setup lists — roles, items, cash categories, wastage
 * types, item descriptions and salary components — plus which items open the
 * lot picker and show on Metal Live. No users, balances, entries, banks or
 * gold rate. From then on each company changes its own copy.
 *
 * Reads one company and writes another on purpose, so it uses DB::table()
 * with company_id spelled out.
 */
class CompanySetupService
{
    /** table => primary key */
    private const LISTS = [
        'roles' => 'id',
        'items' => 'item_id',
        'cash_categories' => 'category_id',
        'wastage_details' => 'waste_id',
        'item_descriptions' => 'id',
        'salary_components' => 'component_id',
    ];

    /** Settings that hold a list of item ids. */
    private const ITEM_SETTINGS = [LotPickerItems::KEY, 'live_metal_report_items'];

    public function copy(Company $from, Company $to): void
    {
        DB::transaction(function () use ($from, $to) {
            $newIds = [];
            foreach (self::LISTS as $table => $key) {
                $newIds[$table] = $this->copyList($table, $key, $from->id, $to->id);
            }

            // A category may sit under another one.
            foreach ($newIds['cash_categories'] as $old => $new) {
                $parent = DB::table('cash_categories')->where('category_id', $old)->value('cash_main_category_id');
                DB::table('cash_categories')->where('category_id', $new)
                    ->update(['cash_main_category_id' => $newIds['cash_categories'][$parent] ?? null]);
            }

            $settings = DB::table('system_settings')->where('company_id', $from->id)
                ->whereIn('setting_key', self::ITEM_SETTINGS)->get();
            foreach ($settings as $setting) {
                $items = array_map(fn ($id) => $newIds['items'][$id] ?? null, (array) json_decode($setting->setting_value, true));
                DB::table('system_settings')->insert([
                    'company_id' => $to->id,
                    'setting_key' => $setting->setting_key,
                    'setting_value' => json_encode(array_values(array_filter($items))),
                    'description' => $setting->description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    /** @return array<int, int> old id => new id */
    private function copyList(string $table, string $key, int $from, int $to): array
    {
        $rows = DB::table($table)->where('company_id', $from)->orderBy($key)->get();
        $ids = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            if (($row['deleted_at'] ?? null) !== null) {
                continue;
            }
            $old = $row[$key];
            unset($row[$key]);
            $row['company_id'] = $to;
            if ($table === 'cash_categories') {
                $row['added_by'] = 0; // whoever added it belongs to the other company
                $row['cash_main_category_id'] = null;
            }
            foreach (['added_at', 'created_at', 'updated_at'] as $stamp) {
                if (array_key_exists($stamp, $row)) {
                    $row[$stamp] = now();
                }
            }
            $ids[$old] = (int) DB::table($table)->insertGetId($row, $key);
        }

        return $ids;
    }
}
