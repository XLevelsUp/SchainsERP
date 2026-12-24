<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Item Conversion's Alloy (agreed 2026-12-24): the legacy screen shows
 * Alloy = Total − Grams beside each conversion. It's kept on the record;
 * existing conversions get it worked out from their own columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gold_conversions', function (Blueprint $table) {
            $table->decimal('alloy_grams', 12, 4)->nullable()->after('converted_grams');
        });

        DB::table('gold_conversions')->update([
            'alloy_grams' => DB::raw('converted_grams - source_grams'),
        ]);
    }

    public function down(): void
    {
        Schema::table('gold_conversions', function (Blueprint $table) {
            $table->dropColumn('alloy_grams');
        });
    }
};
