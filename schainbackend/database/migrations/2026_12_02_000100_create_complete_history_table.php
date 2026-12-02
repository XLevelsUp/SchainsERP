<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Complete history (agreed 2026-12-02): a head closes a stretch of a user's
 * stock ledger, from one stock ID to another, recording the user's closing
 * grams and purity at that point, with an optional rate, hallmark and
 * amount. Read by the Completed History Report (company group). The action
 * that writes these rows is not built yet; until it is, the table is empty.
 *
 *  - from_stock_id / to_stock_id: the first and last stock rows of the
 *    stretch. No foreign key: the history must outlive a reversed entry.
 *  - added_by: the user who completed it (a head); kept if that user goes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complete_history', function (Blueprint $table) {
            $table->id('complete_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('from_stock_id')->nullable();
            $table->unsignedBigInteger('to_stock_id')->nullable();
            $table->decimal('closing_grams', 14, 4)->default(0);
            $table->decimal('closing_purity', 14, 4)->default(0);
            $table->decimal('rate', 14, 2)->default(0);
            $table->decimal('hallmark', 14, 3)->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->unsignedBigInteger('added_by')->nullable();
            $table->timestamp('added_at')->useCurrent();

            $table->foreign('user_id')->references('user_id')->on('user_details')->cascadeOnDelete();
            $table->foreign('added_by')->references('user_id')->on('user_details')->nullOnDelete();
            $table->index(['user_id', 'added_at']);
            $table->index('added_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complete_history');
    }
};
