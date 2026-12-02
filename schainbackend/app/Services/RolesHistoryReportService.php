<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Roles History (agreed 2026-12-01), in the company group of both logins:
 * every user's gold balance, optionally for one role, split the legacy way.
 *
 *  - OUT: users holding the factory's gold (balance 0 or more).
 *  - IN: users the factory owes (a negative balance).
 *  - TOTAL = OUT + IN.
 *
 * The balance is the user's grand total (grams_grand_total /
 * purity_grand_total); gold given to a user raises it. The side follows the
 * purity sign, as the legacy screen does (a user with +grams and -purity is
 * IN); a GRAMS-category user, who has no purity, follows the grams sign.
 *
 * A column the user's category doesn't track is blank (null) and counts in
 * no total: PURITY users have no grams, GRAMS users no purity.
 *
 * Per(%) = purity / grams x 100, when both are there with the same sign;
 * 0 otherwise (the legacy screen shows 0 for e.g. +0.051 g / -0.001 p).
 *
 * OUT is sorted by grams, highest first; IN by grams, lowest (most owed)
 * first. A blank counts as 0. Ties: purity the same way, then name.
 *
 * Admin accounts' role (ADMIN) and deleted users are left out. Read-only:
 * nothing here changes a balance. Who may see it is the routes' business
 * (heads in the app, every admin in the console), since it lists everyone's
 * balances (BalanceVisibility).
 *
 * The company group's Customers page (2026-12-02) is the same sheet for the
 * CUSTOMER role (matched by name), plus each customer's order totals: Order
 * Wgt (order_grand_total) and Pcs. (order_grand_no_of_pcs), as stored on
 * the user. See customers(). The Employees page (2026-12-02) is the sheet
 * for the EMPLOYEE role, figures to 4 decimals. See employees().
 */
class RolesHistoryReportService
{
    private const SCALE = 6;

    /** Roles History: every role but ADMIN, or the one picked. */
    public function report(?int $roleId): array
    {
        $roles = $this->roles(fn ($q) => $q->whereRaw('upper(role) <> ?', ['ADMIN'])
            ->when($roleId !== null, fn ($q) => $q->where('id', $roleId)));

        return [
            'role' => $roleId === null ? null : DB::table('roles')->where('id', $roleId)->select('id', 'role')->first(),
            ...$this->sheet($roles, false),
        ];
    }

    /** The company group's Customers page (2026-12-02): the CUSTOMER role, with order totals. */
    public function customers(): array
    {
        $roles = $this->roles(fn ($q) => $q->whereRaw('upper(role) = ?', ['CUSTOMER']));

        return $this->sheet($roles, true);
    }

    /**
     * The company group's Employees page (2026-12-02): every EMPLOYEE-role
     * user, active or not, with Grams / Purity to 4 decimals as the legacy
     * screen shows them (Per(%) still from the 3-decimal values).
     */
    public function employees(): array
    {
        $roles = $this->roles(fn ($q) => $q->whereRaw('upper(role) = ?', ['EMPLOYEE']));

        return $this->sheet($roles, false, 4);
    }

    /**
     * Role names by id (as text). Roles are looked up first and matched as
     * text: user_details.role_id is a varchar and roles.id a bigint, which
     * PostgreSQL won't compare in a join (see HeadUsers). Names are matched
     * case-insensitively, never by id.
     */
    private function roles(callable $filter)
    {
        return $filter(DB::table('roles'))
            ->pluck('role', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name]);
    }

    /** The OUT / IN tables and the totals for these roles' users. */
    private function sheet($roles, bool $withOrders, int $places = 3): array
    {
        $users = $roles->isEmpty() ? collect() : DB::table('user_details')
            ->where('is_delete', false)
            ->whereIn('role_id', $roles->keys()->all())
            ->get([
                'user_id', 'name', 'user_name', 'category_name', 'role_id',
                'grams_grand_total', 'purity_grand_total', 'last_txn_date', 'is_outside_vendor',
                'order_grand_total', 'order_grand_no_of_pcs',
            ]);

        $sides = ['out' => [], 'in' => []];
        foreach ($users as $user) {
            $user->role_name = $roles[(string) $user->role_id] ?? null;
            $row = $this->row($user, $withOrders, $places);
            $sides[$row['side']][] = $row;
        }

        usort($sides['out'], fn (array $a, array $b) => $this->compare($b, $a) ?: strcmp($a['name'], $b['name']));
        usort($sides['in'], fn (array $a, array $b) => $this->compare($a, $b) ?: strcmp($a['name'], $b['name']));

        $out = $this->section($sides['out'], $withOrders);
        $in = $this->section($sides['in'], $withOrders);

        $total = [
            'grams' => $this->round(bcadd($out['grams_raw'], $in['grams_raw'], self::SCALE), 4),
            'purity' => $this->round(bcadd($out['purity_raw'], $in['purity_raw'], self::SCALE), 4),
        ];
        if ($withOrders) {
            $total['order_weight'] = $this->round(bcadd($out['order_weight_raw'], $in['order_weight_raw'], self::SCALE), 4);
            $total['order_pcs'] = $out['order_pcs'] + $in['order_pcs'];
        }
        foreach (['grams_raw', 'purity_raw', 'order_weight_raw'] as $key) {
            unset($out[$key], $in[$key]);
        }

        return ['out' => $out, 'in' => $in, 'total' => $total];
    }

    private function row(object $user, bool $withOrders, int $places): array
    {
        $category = strtoupper((string) $user->category_name);
        $grams = $category === 'PURITY' ? null : $this->decimal($user->grams_grand_total);
        $purity = $category === 'GRAMS' ? null : $this->decimal($user->purity_grand_total);

        $sign = $purity ?? $grams ?? '0';
        $side = bccomp($sign, '0', self::SCALE) < 0 ? 'in' : 'out';

        // Per(%) from the values rounded to 3 decimals, as the legacy screens
        // work it out (agreed 2026-12-02): -0.0002 / -0.0002 is 0, not 100.
        $percent = '0.000';
        if ($grams !== null && $purity !== null) {
            $g = $this->round($grams, 3);
            $p = $this->round($purity, 3);
            if (bccomp($g, '0', 3) !== 0 && bccomp(bcmul($g, $p, 6), '0', 6) > 0) {
                $percent = $this->round(bcmul(bcdiv($p, $g, self::SCALE + 2), '100', self::SCALE), 3);
            }
        }

        return [
            'side' => $side,
            'user_id' => (int) $user->user_id,
            'name' => (string) ($user->name ?: $user->user_name),
            'role_id' => (int) $user->role_id,
            'role_name' => $user->role_name,
            'category_name' => $user->category_name,
            'grams' => $grams === null ? null : $this->round($grams, $places),
            'purity' => $purity === null ? null : $this->round($purity, $places),
            'percent' => $percent,
            'last_txn_date' => $user->last_txn_date,
            'is_outside_vendor' => (bool) $user->is_outside_vendor,
            ...($withOrders ? [
                'order_weight' => $this->round($this->decimal($user->order_grand_total), 3),
                'order_pcs' => (int) ($user->order_grand_no_of_pcs ?? 0),
            ] : []),
            // Exact values for the sort and the totals; not sent.
            '_grams' => $grams ?? '0',
            '_purity' => $purity ?? '0',
            '_order_weight' => $this->decimal($user->order_grand_total),
        ];
    }

    private function compare(array $a, array $b): int
    {
        return bccomp($a['_grams'], $b['_grams'], self::SCALE) ?: bccomp($a['_purity'], $b['_purity'], self::SCALE);
    }

    private function section(array $rows, bool $withOrders): array
    {
        $grams = '0';
        $purity = '0';
        $orderWeight = '0';
        $orderPcs = 0;
        foreach ($rows as $row) {
            $grams = bcadd($grams, $row['_grams'], self::SCALE);
            $purity = bcadd($purity, $row['_purity'], self::SCALE);
            $orderWeight = bcadd($orderWeight, $row['_order_weight'], self::SCALE);
            $orderPcs += $row['order_pcs'] ?? 0;
        }

        return [
            'rows' => array_map(function (array $row) {
                unset($row['side'], $row['_grams'], $row['_purity'], $row['_order_weight']);

                return $row;
            }, $rows),
            'count' => count($rows),
            'grams' => $this->round($grams, 4),
            'purity' => $this->round($purity, 4),
            ...($withOrders ? ['order_weight' => $this->round($orderWeight, 4), 'order_pcs' => $orderPcs] : []),
            'grams_raw' => $grams,
            'purity_raw' => $purity,
            'order_weight_raw' => $orderWeight,
        ];
    }

    /** A stored double as an exact decimal string. */
    private function decimal($value): string
    {
        return sprintf('%.' . self::SCALE . 'F', (float) ($value ?? 0));
    }

    /** Half away from zero, keeping the sign of a value that rounds to 0 ("-0.000"), as the legacy screen does. */
    private function round(string $value, int $places): string
    {
        $offset = '0.' . str_repeat('0', $places) . '5';
        $negative = bccomp($value, '0', self::SCALE) < 0;
        $rounded = $negative ? bcsub($value, $offset, $places) : bcadd($value, $offset, $places);
        if ($negative && !str_starts_with($rounded, '-')) {
            $rounded = '-' . $rounded;
        }

        return $rounded;
    }
}
