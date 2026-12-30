<?php

namespace Database\Seeders;

use App\Support\CompanyDb;
use Database\Seeders\Support\CompanySeeder;
use Illuminate\Support\Facades\DB;

class ItemSeeder extends CompanySeeder
{
    public function run(): void
    {
        $items = [
            'Metal',
            'GMS Metal',
            'Chain',
            'Bangles',
            'Ring',
            'Necklace',
            'Earrings',
        ];

        foreach ($items as $name) {
            // Skip entirely if already exists — no insert attempted, no PK conflict possible
            $exists = CompanyDb::table('items')->where('item_name', $name)->exists();
            if ($exists) {
                continue;
            }

            try {
                CompanyDb::table('items')->insert([
                    ...CompanyDb::owner(),
                    'item_name'    => $name,
                    'is_active'    => true,
                    'default_touch'=> 91.6,
                    'item_touch'   => 91.6,
                    // Next free order number (2026-11-24).
                    'order_no'     => ((int) CompanyDb::table('items')->max('order_no')) + 1,
                ]);
            } catch (\Exception $e) {
                // If PK conflict due to sequence issue, reset sequence and retry
                if (str_contains($e->getMessage(), 'duplicate key')) {
                    DB::statement("SELECT setval('items_item_id_seq', (SELECT MAX(item_id) FROM items) + 1)");
                    CompanyDb::table('items')->insert([
                        ...CompanyDb::owner(),
                        'item_name'    => $name,
                        'is_active'    => true,
                        'default_touch'=> 91.6,
                        'item_touch'   => 91.6,
                        // Next free order number (2026-11-24).
                        'order_no'     => ((int) CompanyDb::table('items')->max('order_no')) + 1,
                    ]);
                }
            }
        }
    }
}
