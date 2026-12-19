<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which Cash Management actions a role's users can take (agreed 2026-12-19):
 * a list of App\Support\CashActions keys, changed on the console's Roles page.
 *
 * Null (every existing role) = the role's starting values, worked out by name
 * in CashActions: SALARY = PAY and RECEIVE, every other role all seven. So
 * nothing is written to existing rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->json('cash_actions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('cash_actions');
        });
    }
};
