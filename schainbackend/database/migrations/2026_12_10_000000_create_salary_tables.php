<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salary (agreed 2026-12-10): the legacy Salary Components, Salary Details
 * and Salary Given Details screens, in the admin console.
 *
 *  - user_details.monthly_basic_salary: whole rupees. When set, the user's
 *    per_day_salary is worked out from it (basic / 30.5, rounded; Sundays
 *    are paid days, App\Support\SalaryRules).
 *  - salary_components: the master list Salary Details picks its Salary
 *    Type from. The percentage is stored and shown only (agreed).
 *  - salary_details: one pay period of one salary person for one component:
 *    working days (calendar days - leave days) x the per-day salary copied
 *    when the period is saved.
 *  - salary_given_details: what was paid. A Cash Out to a salary person
 *    writes one automatically (source CASH, linked to the cash entry); the
 *    admin can also record one by hand (source MANUAL, no cash moves).
 *
 * The five legacy components are added so Salary Details has types to pick
 * from on day one; they can be edited or switched off.
 */
return new class extends Migration
{
    private const LEGACY_COMPONENTS = [
        ['BONUS', '10'],
        ['MEDICAL', '5'],
        ['OT', '10'],
        ['BASIC SALARY', '40'],
        ['WASTAGE', '30'],
    ];

    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->unsignedInteger('monthly_basic_salary')->nullable()->after('per_day_salary');
        });

        Schema::create('salary_components', function (Blueprint $table) {
            $table->id('component_id');
            $table->string('component_name', 100)->unique();
            $table->decimal('percentage', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('salary_details', function (Blueprint $table) {
            $table->id('salary_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('salary_component_id');
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedInteger('working_days');
            $table->unsignedInteger('leave_days')->default(0);
            $table->unsignedInteger('per_day_salary');
            $table->decimal('total_salary', 15, 2);
            $table->unsignedBigInteger('added_by_admin_id')->nullable();
            $table->timestamps();

            $table->foreign('employee_id')->references('user_id')->on('user_details')->cascadeOnDelete();
            // A component still used by a period can't be deleted (switch it off instead).
            $table->foreign('salary_component_id')->references('component_id')->on('salary_components')->restrictOnDelete();
            $table->foreign('added_by_admin_id')->references('id')->on('admins')->nullOnDelete();
            $table->index(['employee_id', 'from_date']);
            $table->index('from_date');
        });

        Schema::create('salary_given_details', function (Blueprint $table) {
            $table->id('given_id');
            $table->unsignedBigInteger('employee_id');
            $table->date('given_date');
            $table->decimal('amount', 15, 2);
            $table->string('remarks', 500)->nullable();
            $table->enum('source', ['CASH', 'MANUAL'])->default('MANUAL');
            // One Salary Given row per cash entry at most.
            $table->unsignedBigInteger('cash_txn_id')->nullable()->unique();
            $table->unsignedBigInteger('added_by_user_id')->nullable();
            $table->unsignedBigInteger('added_by_admin_id')->nullable();
            $table->timestamps();

            $table->foreign('employee_id')->references('user_id')->on('user_details')->cascadeOnDelete();
            $table->foreign('cash_txn_id')->references('txn_id')->on('cash_txn_details')->nullOnDelete();
            $table->foreign('added_by_user_id')->references('user_id')->on('user_details')->nullOnDelete();
            $table->foreign('added_by_admin_id')->references('id')->on('admins')->nullOnDelete();
            $table->index(['employee_id', 'given_date']);
            $table->index('given_date');
        });

        $now = now();
        foreach (self::LEGACY_COMPONENTS as [$name, $percentage]) {
            DB::table('salary_components')->insertOrIgnore([
                'component_name' => $name,
                'percentage' => $percentage,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_given_details');
        Schema::dropIfExists('salary_details');
        Schema::dropIfExists('salary_components');

        Schema::table('user_details', function (Blueprint $table) {
            $table->dropColumn('monthly_basic_salary');
        });
    }
};
