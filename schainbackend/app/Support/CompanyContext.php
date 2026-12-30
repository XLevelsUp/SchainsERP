<?php

namespace App\Support;

use App\Exceptions\MissingCompanyException;
use Closure;

/**
 * Which company the code is working for (agreed 2026-12-30).
 *
 * Every business row belongs to one company (`company_id`). A request's
 * company is its signed-in account's, set by EnsureCompany right after the
 * token check; nothing the browser sends can change it. Without one, a
 * company query throws instead of returning every company's rows.
 *
 * What applies it:
 *  - models:             App\Models\Concerns\BelongsToCompany
 *  - query builder:      App\Support\CompanyDb::table() (never CompanyDb::table())
 *  - exists / unique:    App\Support\CompanyPresenceVerifier
 */
final class CompanyContext
{
    /**
     * Every table whose rows belong to a company. `admins` and `system_logs`
     * carry company_id too but aren't here: signing in looks an admin up
     * before there is a company, and master actions are logged with none.
     */
    public const TABLES = [
        'bank_details', 'billing_entries', 'cash_categories', 'cash_head_employee_mappings',
        'cash_to_gold', 'cash_to_gold_amount_sources', 'cash_txn_details', 'cash_txn_images',
        'column_preferences', 'complete_history', 'customer_touch', 'customer_touch_user_mappings',
        'fitem_boxes', 'fitem_histories', 'gms_history', 'gms_in_histories', 'gold_conversion_alloys',
        'gold_conversions', 'head_employee_mappings', 'item_change_history', 'item_descriptions',
        'items', 'numeric_wastage_in_records', 'numeric_wastages', 'opening_balance_updates',
        'order_details', 'over_all_bills', 'phone_book', 'reminders', 'roles', 'salary_components',
        'salary_details', 'salary_given_details', 'stock_details', 'stock_in_details',
        'system_settings', 'user_details', 'users_items_mappings', 'wastage_details',
    ];

    private static ?int $id = null;

    public static function set(?int $companyId): void
    {
        self::$id = $companyId;
    }

    /** The company, or null outside one (sign-in, the master console, artisan). */
    public static function current(): ?int
    {
        return self::$id;
    }

    /** The company; throws when there is none. */
    public static function id(): int
    {
        return self::$id ?? throw new MissingCompanyException();
    }

    /** Runs $work for one company, then puts the previous one back. */
    public static function run(int $companyId, Closure $work): mixed
    {
        $previous = self::$id;
        self::$id = $companyId;

        try {
            return $work();
        } finally {
            self::$id = $previous;
        }
    }

    public static function covers(string $table): bool
    {
        return in_array($table, self::TABLES, true);
    }
}
