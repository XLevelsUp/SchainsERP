<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A saved salary period goes into Cash Management (agreed 2026-12-17).
 *
 *  - salary_details.head_id: the head that stands for the company in the
 *    period's cash entry (picked on Salary Details). Null on periods saved
 *    before this change.
 *  - salary_details.cash_txn_id: that cash entry (type SALARY, the salary
 *    person -> the head; App\Support\SalaryCashLink). Null on older periods,
 *    which have none. A period with one can't be deleted (agreed).
 *
 * Existing periods are left as they are: no cash entry is made for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_details', function (Blueprint $table) {
            $table->unsignedBigInteger('head_id')->nullable()->after('salary_component_id');
            $table->unsignedBigInteger('cash_txn_id')->nullable()->unique()->after('total_salary');

            $table->foreign('head_id')->references('user_id')->on('user_details')->nullOnDelete();
            $table->foreign('cash_txn_id')->references('txn_id')->on('cash_txn_details')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('salary_details', function (Blueprint $table) {
            $table->dropForeign(['head_id']);
            $table->dropForeign(['cash_txn_id']);
            $table->dropUnique(['cash_txn_id']);
            $table->dropColumn(['head_id', 'cash_txn_id']);
        });
    }
};
