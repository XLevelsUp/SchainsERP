<?php

use App\Support\CompanyContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Removes company_id's temporary default (see 2026_12_30_000000): from here
 * on a save that doesn't say its company fails instead of landing in the
 * first one.
 *
 * RUN THIS ONLY WITH THE NEW VERSION DEPLOYED. A server still on the older
 * version can't save anything once it has run. Render runs it by itself as
 * the new version starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->eachTable('DROP DEFAULT');
    }

    public function down(): void
    {
        $this->eachTable('SET DEFAULT 1');
    }

    private function eachTable(string $change): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach ([...CompanyContext::TABLES, 'admins', 'system_logs'] as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN company_id {$change}");
        }
    }
};
