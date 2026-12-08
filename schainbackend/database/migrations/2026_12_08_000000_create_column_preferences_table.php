<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each account's column setup for the listing tables (2026-12-08): which
 * columns of a table are hidden and in what order the rest show.
 *
 * One row per account and table. The owner is either an app user (user_id)
 * or an admin console account (admin_id), never both. `table_key` names the
 * table (the frontend's key, e.g. "users"). Only hidden columns are stored,
 * so a column added to a screen later shows by default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('column_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('table_key', 80);
            $table->json('hidden_columns');
            $table->json('column_order');
            $table->timestamps();

            // NULLs don't collide, so each index covers only its own realm.
            $table->unique(['user_id', 'table_key']);
            $table->unique(['admin_id', 'table_key']);

            $table->foreign('user_id')->references('user_id')->on('user_details')->cascadeOnDelete();
            $table->foreign('admin_id')->references('id')->on('admins')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('column_preferences');
    }
};
