<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * DB::table() for a company's tables: only the current company's rows. Use
 * it everywhere instead of DB::table(), which knows nothing about companies
 * (CompanyIsolationTest fails on a bare DB::table() in app/).
 *
 * An insert must carry the company itself: `...CompanyDb::owner()`.
 */
final class CompanyDb
{
    /** $table may carry an alias: 'complete_history as ch'. */
    public static function table(string $table): Builder
    {
        $parts = preg_split('/\s+as\s+/i', trim($table));
        if (!CompanyContext::covers($parts[0])) {
            throw new InvalidArgumentException("{$parts[0]} is not a company table.");
        }

        return DB::table($table)->where(($parts[1] ?? $parts[0]) . '.company_id', CompanyContext::id());
    }

    /** @return array{company_id: int} */
    public static function owner(): array
    {
        return ['company_id' => CompanyContext::id()];
    }
}
