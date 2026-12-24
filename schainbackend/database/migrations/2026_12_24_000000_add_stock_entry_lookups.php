<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The legacy Stocks screen's NEW OUT row (agreed 2026-12-24):
 *  - a Waste dropdown, read from wastage_details, that fills the row's
 *    waste %: wastage_details existed but was empty, so the legacy list is
 *    added when the table has no rows;
 *  - a Description dropdown that fills the row's item remarks: a new
 *    item_descriptions table with the legacy list.
 * Values copied from the live legacy screen (read only) on 2026-12-23.
 */
return new class extends Migration
{
    private const WASTE_TYPES = [
        ['SORAI BERADAI', '1.200'],
        ['RUVIE DYE', '0.180'],
        ['KAMBI', '0.100'],
        ['BENGALI CUTTING', '0.200'],
        ['READY BALLS', '0.00016'],
        ['CAST PS', '0.350'],
        ['HM POLISH CUTTING', '0.400'],
        ['MACHINE SCREW', '0.500'],
    ];

    // The legacy list, in its (alphabetical) dropdown order.
    private const DESCRIPTIONS = [
        'B / LET', 'BALLS', 'BANGLE', 'BDL', 'BERADAI', 'DOLER', 'DYE',
        'G R', 'KAMBI', 'L R', 'NECKLESS', 'S / BOX', 'STUD',
    ];

    public function up(): void
    {
        if (DB::table('wastage_details')->count() === 0) {
            DB::table('wastage_details')->insert(array_map(
                fn (array $row) => ['waste_name' => $row[0], 'waste_value' => $row[1]],
                self::WASTE_TYPES,
            ));
        }

        Schema::create('item_descriptions', function (Blueprint $table) {
            $table->id();
            $table->string('description', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('item_descriptions')->insert(array_map(
            fn (string $description) => ['description' => $description, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            self::DESCRIPTIONS,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('item_descriptions');
        DB::table('wastage_details')->whereIn('waste_name', array_column(self::WASTE_TYPES, 0))->delete();
    }
};
