<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FITEM IN (2026-12-24) is saved where every Stock In entry is,
 * stock_in_details, so its fitem_histories row links there:
 * fitem_stock_in_id is new and fitem_stock_out_id becomes nullable (an
 * IN row has no stock_details entry). Existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fitem_histories', function (Blueprint $table) {
            $table->unsignedBigInteger('fitem_stock_out_id')->nullable()->change();
            $table->unsignedBigInteger('fitem_stock_in_id')->nullable()->after('fitem_stock_out_id');
            $table->foreign('fitem_stock_in_id')->references('stock_in_detail_id')->on('stock_in_details')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('fitem_histories', function (Blueprint $table) {
            $table->dropForeign(['fitem_stock_in_id']);
            $table->dropColumn('fitem_stock_in_id');
        });
        // fitem_stock_out_id stays nullable: IN rows saved meanwhile have none.
    }
};
