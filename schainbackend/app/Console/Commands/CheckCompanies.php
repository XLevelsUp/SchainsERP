<?php

namespace App\Console\Commands;

use App\Support\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only: looks for rows that point at another company's row (a stock
 * entry of one company naming a user of the other, say). There should never
 * be any. Checks every foreign key between company tables, plus the few
 * links the database has no foreign key for.
 */
class CheckCompanies extends Command
{
    protected $signature = 'company:check';

    protected $description = 'Check that no record points at another company\'s record (read-only)';

    /** Links without a foreign key: table => [column => [parent table, parent key]] */
    private const LOOSE_LINKS = [
        'cash_txn_details' => ['category_id' => ['cash_categories', 'category_id'], 'bank_account_id' => ['bank_details', 'bank_id']],
        'user_details' => ['role_id' => ['roles', 'id']],
        'cash_categories' => ['cash_main_category_id' => ['cash_categories', 'category_id']],
    ];

    public function handle(): int
    {
        $links = [];
        foreach (CompanyContext::TABLES as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if (count($key['columns']) === 1 && CompanyContext::covers($key['foreign_table'])) {
                    $links["{$table}.{$key['columns'][0]}"] = [$table, $key['columns'][0], $key['foreign_table'], $key['foreign_columns'][0]];
                }
            }
            foreach (self::LOOSE_LINKS[$table] ?? [] as $column => [$parent, $parentKey]) {
                $links["{$table}.{$column}"] = [$table, $column, $parent, $parentKey];
            }
        }

        $bad = 0;
        foreach ($links as $label => [$table, $column, $parent, $parentKey]) {
            $count = DB::table("{$table} as c")
                ->join("{$parent} as p", fn ($join) => $join->whereRaw("CAST(p.{$parentKey} AS varchar(20)) = CAST(c.{$column} AS varchar(20))"))
                ->whereColumn('c.company_id', '<>', 'p.company_id')
                ->count();
            if ($count > 0) {
                $bad += $count;
                $this->error("{$label}: {$count} row(s) point at another company's {$parent}.");
            }
        }

        $bad === 0
            ? $this->info('OK: ' . count($links) . ' links checked, none crosses companies.')
            : $this->error("{$bad} row(s) cross companies.");

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}
