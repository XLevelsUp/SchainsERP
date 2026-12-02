<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Closing Stock's Item Settings (agreed 2026-12-02): the % each item counts
 * at in the Head Wise Report (its Touch row, Answer row and each head's
 * Total), set from the report's gear. Separate from the item's own touch
 * (the legacy values differ: METAL 100, STONE 0.001).
 *
 * Null = never set, which counts as 0% (agreed 2026-12-02). Existing rows
 * stay null; nothing is backfilled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->decimal('closing_stock_touch', 8, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('closing_stock_touch');
        });
    }
};
