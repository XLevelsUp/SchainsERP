<?php

namespace App\Services;

use App\Support\CompanyDb;
use Illuminate\Support\Carbon;

/**
 * Closing Stock (agreed 2026-12-02), in the company group of both logins:
 * the legacy "Closing Stock" screen for one day. Read-only; nothing here
 * changes a balance.
 *
 * Closing Stock section (pure gold):
 *  - Daily Wastage, Daily Gold Wastage (2026-12-03): the day's Wastage
 *    Report / Gold Wastage Report (GOLD item) TOTAL wastage purity, grams in
 *    brackets (WastageReportService::dailyLine).
 *  - Per Day Expense: the day's EXPENSE cash entries (every head, every
 *    category), as Cash Transaction History filtered to EXPENSE shows them.
 *  - Per Day Salary: per_day_salary of every active salary person.
 *  - Stone Stock, Gms Stone Out: 0 and pending (no screens yet).
 *  - Complete History Closing Purity: closing_purity of the day's
 *    complete_history rows.
 *  - Total = (Expense + Salary) / Per Gram Price + Complete History purity.
 *  - Answer = (Daily Wastage + Daily Gold Wastage + Stone Stock + Gms Stone
 *    Out + a fifth term still to come) - Total.
 *  - Prev Day Stock: 0 until Save Page is built (its rules are pending).
 *  - Closing Stock = Prev Day Stock + Answer.
 *
 * Comparison: Role Wise Cash (its total / Per Gram Price) + Role Wise Gold =
 * Actual Closing Stock; Actual - Closing Stock is an Inhand Excess when
 * positive, a Shortage when negative.
 *
 * Head Wise Report: every HEAD user's grams of each active item (Orders No
 * order); null (NIL) where the head doesn't have the item. Each item counts
 * at its Item Settings % (items.closing_stock_touch; never set = 0%,
 * agreed). A head's Total = sum of grams x % / 100; the Answer row = the
 * item's total grams x % / 100; Grand Total = sum of the Answer row.
 *
 * Role Wise Cash Report: BANK (the banks' ledger balances), then each role's
 * users' cash balance (rak_cash_balance only, agreed: RTGS money sits in the
 * banks). Role Wise Gold Report: each role's users' purity balance, the same
 * as Roles History's TOTAL purity (GRAMS users have none). A role without
 * users is null (NIL). ADMIN and deleted users are left out; the gold report
 * also leaves out SALARY, as the legacy screen does.
 *
 * Figures are worked out the legacy way: every product is rounded to 3
 * decimals before it is added up (the legacy Grand Total 616.322 is the sum
 * of the rounded Answer row). Everything returns as 3-decimal strings,
 * money as 2-decimal; null where the Per Gram Price isn't set yet.
 */
class ClosingStockReportService
{
    public const PER_GRAM_PRICE_KEY = 'per_gram_price';

    private const SCALE = 8;

    /** Per Day Expense: Pay (EXPENSE) and Auto Entry, the head's petty expense. */
    public const EXPENSE_TYPES = ['EXPENSE', 'AUTO_ENTRY'];

    /** Roles listed first, as on the legacy screen; the rest follow by id. */
    private const ROLE_ORDER = ['HEAD', 'EMPLOYEE', 'CUSTOMER'];

    public function __construct(private readonly WastageReportService $wastage)
    {
    }

    public function report(string $date): array
    {
        $from = Carbon::parse($date)->startOfDay();
        $to = $from->copy()->addDay();
        $rate = $this->perGramPrice();

        $roles = $this->roles();
        $roleCash = $this->roleCash($roles, $rate);
        $roleGold = $this->roleGold($roles);

        $closing = $this->closing($from, $to, $rate);

        return [
            'date' => $from->toDateString(),
            'per_gram_price' => $rate,
            'closing' => $closing,
            'comparison' => $this->comparison($roleCash['answer'], $roleGold['total'], $closing['closing_stock']),
            'head_wise' => $this->headWise(),
            'role_cash' => $roleCash,
            'role_gold' => $roleGold,
        ];
    }

    /** The Per Gram Price setting (today's gold rate), or null when it isn't set. */
    public function perGramPrice(): ?string
    {
        $raw = CompanyDb::table('system_settings')->where('setting_key', self::PER_GRAM_PRICE_KEY)->value('setting_value');
        $value = $raw === null ? null : json_decode((string) $raw, true);
        if (! is_numeric($value) || bccomp((string) $value, '0', self::SCALE) <= 0) {
            return null;
        }

        return $this->round((string) $value, 2);
    }

    private function closing(Carbon $from, Carbon $to, ?string $rate): array
    {
        $pending = ['purity' => '0.000', 'grams' => '0.000', 'pending' => true];

        // Pay entries plus Auto Entry, the head's own petty expense (2026-12-22).
        $expense = $this->decimal(CompanyDb::table('cash_txn_details')
            ->whereIn('type', self::EXPENSE_TYPES)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->sum('amount'));

        $salary = $this->decimal(CompanyDb::table('user_details')
            ->where('is_salary_person', true)->where('is_active', true)->where('is_delete', false)
            ->sum('per_day_salary'));

        $complete = $this->round($this->decimal(CompanyDb::table('complete_history')
            ->where('added_at', '>=', $from)->where('added_at', '<', $to)
            ->sum('closing_purity')), 3);

        // The legacy formula shows each step rounded: (100+7531)/13000 => 0.587.
        $cashPurity = $rate === null ? null : $this->round(bcdiv(bcadd($expense, $salary, self::SCALE), $rate, self::SCALE), 3);
        $total = $cashPurity === null ? null : $this->round(bcadd($cashPurity, $complete, self::SCALE), 3);

        $day = $from->toDateString();
        $dailyWastage = $this->wastage->dailyLine('fitem', $day);
        $dailyGoldWastage = $this->wastage->dailyLine('gold', $day);

        // The fifth term of the legacy Answer is still to come (pending).
        $terms = [$dailyWastage['purity'], $dailyGoldWastage['purity'], $pending['purity'], $pending['purity'], '0.000'];
        $wastage = $this->round(array_reduce($terms, fn ($sum, $t) => bcadd($sum, $t, self::SCALE), '0'), 3);
        $answer = $total === null ? null : $this->round(bcsub($wastage, $total, self::SCALE), 3);

        $prev = '0.000';
        $closingStock = $answer === null ? null : $this->round(bcadd($prev, $answer, self::SCALE), 3);

        return [
            'daily_wastage' => $dailyWastage,
            'daily_gold_wastage' => $dailyGoldWastage,
            'per_day_expense' => $this->round($expense, 2),
            'per_day_salary' => $this->round($salary, 2),
            'stone_stock' => $pending,
            'gms_stone_out' => $pending,
            'complete_history_purity' => $complete,
            'cash_purity' => $cashPurity,
            'total' => $total,
            'answer_terms' => $terms,
            'answer_wastage' => $wastage,
            'answer' => $answer,
            'prev_day_stock' => $prev,
            'prev_day_stock_pending' => true,
            'closing_stock' => $closingStock,
        ];
    }

    private function comparison(?string $roleCash, string $roleGold, ?string $closingStock): array
    {
        $actual = $roleCash === null ? null : $this->round(bcadd($roleCash, $roleGold, self::SCALE), 3);
        $difference = ($actual === null || $closingStock === null) ? null : $this->round(bcsub($actual, $closingStock, self::SCALE), 3);
        $status = match (true) {
            $difference === null => null,
            bccomp($difference, '0', 3) > 0 => 'excess',
            bccomp($difference, '0', 3) < 0 => 'shortage',
            default => null,
        };

        return [
            'role_cash' => $roleCash,
            'role_gold' => $roleGold,
            'actual' => $actual,
            'difference' => $difference,
            'status' => $status,
        ];
    }

    private function headWise(): array
    {
        $items = CompanyDb::table('items')->where('is_active', true)
            ->orderBy('order_no')->orderBy('item_name')
            ->get(['item_id', 'item_name', 'closing_stock_touch']);

        $headRoleIds = $this->roles()->filter(fn ($name) => strtoupper($name) === 'HEAD')->keys()->all();
        $heads = empty($headRoleIds) ? collect() : CompanyDb::table('user_details')
            ->where('is_delete', false)->whereIn('role_id', $headRoleIds)
            ->orderBy('user_id')
            ->get(['user_id', 'name', 'user_name']);

        $balances = $heads->isEmpty() || $items->isEmpty() ? collect() : CompanyDb::table('users_items_mappings')
            ->whereIn('user_id', $heads->pluck('user_id')->all())
            ->whereIn('item_id', $items->pluck('item_id')->all())
            ->get(['user_id', 'item_id', 'item_grams_total'])
            ->groupBy(fn ($row) => $row->user_id . ':' . $row->item_id);

        $touch = fn (object $item) => $item->closing_stock_touch === null ? '0' : $this->decimal($item->closing_stock_touch);
        $columnGrams = array_fill_keys($items->pluck('item_id')->all(), null);

        $rows = [];
        foreach ($heads as $head) {
            $cells = [];
            $total = '0';
            foreach ($items as $item) {
                $found = $balances->get($head->user_id . ':' . $item->item_id);
                if ($found === null) {
                    $cells[] = ['item_id' => (int) $item->item_id, 'grams' => null];
                    continue;
                }
                $grams = $this->decimal($found->reduce(fn ($sum, $r) => bcadd($sum, $this->decimal($r->item_grams_total), self::SCALE), '0'));
                $cells[] = ['item_id' => (int) $item->item_id, 'grams' => $this->round($grams, 3)];
                $total = bcadd($total, $this->round($this->percentOf($grams, $touch($item)), 3), self::SCALE);
                $columnGrams[$item->item_id] = bcadd($columnGrams[$item->item_id] ?? '0', $grams, self::SCALE);
            }
            $rows[] = [
                'user_id' => (int) $head->user_id,
                'name' => $head->name ?: $head->user_name,
                'cells' => $cells,
                'total' => $this->round($total, 3),
            ];
        }

        $columns = [];
        $grand = '0';
        foreach ($items as $item) {
            $grams = $columnGrams[$item->item_id];
            $answer = $grams === null ? null : $this->round($this->percentOf($grams, $touch($item)), 3);
            if ($answer !== null) {
                $grand = bcadd($grand, $answer, self::SCALE);
            }
            $columns[] = [
                'item_id' => (int) $item->item_id,
                'item_name' => $item->item_name,
                'touch' => $item->closing_stock_touch === null ? null : $this->round($this->decimal($item->closing_stock_touch), 3),
                'total' => $grams === null ? null : $this->round($grams, 3),
                'answer' => $answer,
            ];
        }

        return ['items' => $columns, 'heads' => $rows, 'grand_total' => $this->round($grand, 3)];
    }

    private function roleCash($roles, ?string $rate): array
    {
        $bank = $this->decimal(CompanyDb::table('bank_details')->sum('ledger_balance'));
        $rows = [['key' => 'BANK', 'role_id' => null, 'label' => 'BANK', 'total' => $this->round($bank, 2)]];
        $total = $bank;

        $sums = $this->roleSums($roles, 'rak_cash_balance', false);
        foreach ($this->ordered($roles) as $id => $name) {
            $sum = $sums[$id] ?? null;
            if ($sum !== null) {
                $total = bcadd($total, $sum, self::SCALE);
            }
            $rows[] = ['key' => 'ROLE_' . $id, 'role_id' => (int) $id, 'label' => $name, 'total' => $sum === null ? null : $this->round($sum, 2)];
        }

        $total = $this->round($total, 2);

        return [
            'rows' => $rows,
            'total' => $total,
            'answer' => $rate === null ? null : $this->round(bcdiv($total, $rate, self::SCALE), 3),
        ];
    }

    private function roleGold($roles): array
    {
        $roles = $roles->reject(fn ($name) => strtoupper($name) === 'SALARY');
        $sums = $this->roleSums($roles, 'purity_grand_total', true);

        $rows = [];
        $total = '0';
        foreach ($this->ordered($roles) as $id => $name) {
            $sum = $sums[$id] ?? null;
            if ($sum !== null) {
                $sum = $this->round($sum, 3);
                $total = bcadd($total, $sum, self::SCALE);
            }
            $rows[] = ['role_id' => (int) $id, 'label' => $name, 'total' => $sum];
        }

        return ['rows' => $rows, 'total' => $this->round($total, 3)];
    }

    /**
     * Each role's sum of a balance column over its users (not deleted), as
     * strings keyed by role id; a role without users is missing (NIL). For
     * purity, GRAMS-category users (who have no purity) count in nothing.
     */
    private function roleSums($roles, string $column, bool $purity): array
    {
        if ($roles->isEmpty()) {
            return [];
        }

        $users = CompanyDb::table('user_details')
            ->where('is_delete', false)
            ->whereIn('role_id', $roles->keys()->all())
            ->get(['role_id', 'category_name', $column]);

        $sums = [];
        foreach ($users as $user) {
            if ($purity && strtoupper((string) $user->category_name) === 'GRAMS') {
                continue;
            }
            $id = (string) $user->role_id;
            $sums[$id] = bcadd($sums[$id] ?? '0', $this->decimal($user->{$column}), self::SCALE);
        }

        return $sums;
    }

    /** Role names by id (as text), ADMIN left out. Matched by name, never by id. */
    private function roles()
    {
        return CompanyDb::table('roles')->whereRaw('upper(role) <> ?', ['ADMIN'])->orderBy('id')
            ->pluck('role', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name]);
    }

    /** HEAD, EMPLOYEE, CUSTOMER first (the legacy order), then the rest by id. */
    private function ordered($roles): array
    {
        $rank = fn ($name) => ($i = array_search(strtoupper($name), self::ROLE_ORDER, true)) === false ? count(self::ROLE_ORDER) : $i;
        $list = $roles->all();
        uksort($list, fn ($a, $b) => [$rank($list[$a]), (int) $a] <=> [$rank($list[$b]), (int) $b]);

        return $list;
    }

    private function percentOf(string $grams, string $percent): string
    {
        return bcdiv(bcmul($grams, $percent, self::SCALE), '100', self::SCALE);
    }

    private function decimal($value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        $text = is_float($value) ? sprintf('%.10F', $value) : trim((string) $value);

        return is_numeric($text) ? $text : '0';
    }

    /** Half away from zero, keeping the sign of a value that rounds to 0 ("-0.000"). */
    private function round(string $value, int $places): string
    {
        $offset = '0.' . str_repeat('0', $places) . '5';
        $negative = str_starts_with(ltrim($value), '-');
        $rounded = $negative
            ? bcsub($value, $offset, $places)
            : bcadd($value, $offset, $places);

        if ($negative && ! str_starts_with($rounded, '-')) {
            $rounded = '-' . $rounded;
        }

        return $rounded;
    }
}
