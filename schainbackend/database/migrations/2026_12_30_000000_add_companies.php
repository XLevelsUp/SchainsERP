<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Companies (agreed 2026-12-30). Every business row gets a company_id, and
 * everything saved so far becomes the first company's (NIHAA JEWELS).
 *
 * company_id starts with a default of 1, so a server still running the
 * version before this one keeps saving correctly on the same database. The
 * next migration removes the default once the new version is deployed.
 *
 * Names, phone numbers, order numbers and settings become unique within a
 * company instead of across the system.
 */
return new class extends Migration
{
    private const FIRST_COMPANY = 1;

    private const TABLES = [
        'bank_details', 'billing_entries', 'cash_categories', 'cash_head_employee_mappings',
        'cash_to_gold', 'cash_to_gold_amount_sources', 'cash_txn_details', 'cash_txn_images',
        'column_preferences', 'complete_history', 'customer_touch', 'customer_touch_user_mappings',
        'fitem_boxes', 'fitem_histories', 'gms_history', 'gms_in_histories', 'gold_conversion_alloys',
        'gold_conversions', 'head_employee_mappings', 'item_change_history', 'item_descriptions',
        'items', 'numeric_wastage_in_records', 'numeric_wastages', 'opening_balance_updates',
        'order_details', 'over_all_bills', 'phone_book', 'reminders', 'roles', 'salary_components',
        'salary_details', 'salary_given_details', 'stock_details', 'stock_in_details',
        'system_settings', 'user_details', 'users_items_mappings', 'wastage_details',
        'admins', 'system_logs',
    ];

    private const UNIQUE_PER_COMPANY = [
        'user_details' => ['user_name', 'phone_no', 'additional_phone_no', 'system_id'],
        'phone_book' => ['phone_no'],
        'items' => ['order_no'],
        'salary_components' => ['component_name'],
        'system_settings' => ['setting_key'],
        'item_descriptions' => ['description'],
    ];

    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('code', 20)->unique();
            $table->string('phone_no', 15)->nullable();
            $table->string('address', 400)->nullable();
            $table->string('logo')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('masters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('user_name', 50)->unique();
            $table->string('password_hash');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamps();
        });

        $saved = DB::table('system_settings')->where('setting_key', 'company_name')->value('setting_value');
        $name = is_string($saved) ? json_decode($saved, true) : null;
        $id = DB::table('companies')->insertGetId([
            'name' => is_string($name) && trim($name) !== '' ? trim($name) : 'NIHAA JEWELS',
            'code' => 'NIHAA',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($id !== self::FIRST_COMPANY) {
            throw new RuntimeException("The first company got id {$id}, expected " . self::FIRST_COMPANY . '.');
        }

        $sqlite = DB::getDriverName() === 'sqlite';

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name, $sqlite) {
                $column = $table->unsignedBigInteger('company_id');
                if ($sqlite) {
                    // SQLite (tests) can't add a required column or a foreign
                    // key to an existing table; Tests\TestCase requires it.
                    $column->nullable();
                } else {
                    $column->default(self::FIRST_COMPANY)->nullable($name === 'system_logs');
                    $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
                }
                // One admin per company; every other table is looked up by company.
                $name === 'admins' ? $table->unique('company_id') : $table->index('company_id');
            });
            if ($sqlite) {
                DB::table($name)->update(['company_id' => self::FIRST_COMPANY]);
            }
        }

        // Who did it, for the master console's entries (they have no company).
        Schema::table('system_logs', function (Blueprint $table) use ($sqlite) {
            $table->unsignedBigInteger('master_id')->nullable();
            if (!$sqlite) {
                $table->foreign('master_id')->references('id')->on('masters')->nullOnDelete();
            }
        });

        foreach (self::UNIQUE_PER_COMPANY as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->dropUnique([$column]);
                    $table->unique(['company_id', $column]);
                }
            });
        }
    }

    public function down(): void
    {
        if (DB::table('companies')->count() > 1) {
            throw new RuntimeException('More than one company exists: undoing this would mix their data. Move the others out first.');
        }

        foreach (self::UNIQUE_PER_COMPANY as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->dropUnique(['company_id', $column]);
                    $table->unique($column);
                }
            });
        }

        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('system_logs', function (Blueprint $table) use ($sqlite) {
            if (!$sqlite) {
                $table->dropForeign(['master_id']);
            }
            $table->dropColumn('master_id');
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name, $sqlite) {
                if (!$sqlite) {
                    $table->dropForeign(['company_id']);
                }
                $name === 'admins' ? $table->dropUnique(['company_id']) : $table->dropIndex(['company_id']);
                $table->dropColumn('company_id');
            });
        }

        Schema::dropIfExists('masters');
        Schema::dropIfExists('companies');
    }
};
